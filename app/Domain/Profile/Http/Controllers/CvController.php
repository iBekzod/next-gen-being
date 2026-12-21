<?php

namespace App\Domain\Profile\Http\Controllers;

use App\Domain\Profile\Cv\CvExtractor;
use App\Domain\Profile\Jobs\ProcessCvJob;
use App\Domain\Profile\Models\AiJob;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileMessage;
use App\Domain\Profile\Pii\Masker;
use App\Domain\Profile\Services\AiGate;
use App\Domain\Profile\Services\ChatPresenter;
use App\Domain\Profile\Services\JobPresenter;
use App\Domain\Profile\Services\QuotaService;
use App\Domain\Profile\Support\ProfileApiException;
use App\Domain\Profile\Support\RequestLocale;
use App\Domain\Profile\Services\CvPipeline;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CvController
{
    public function store(Request $request, Profile $profile, QuotaService $quota, AiGate $gate, ChatPresenter $chat, JobPresenter $jobs): JsonResponse
    {
        Gate::authorize('update', $profile);
        $user = $request->user();

        Validator::make($request->all(), ['locale' => ['nullable', 'in:uz,ru,en']])->validate();
        $locale = RequestLocale::from($request, $request->input('locale'));

        if (! filter_var($request->input('consent'), FILTER_VALIDATE_BOOLEAN)) {
            throw ProfileApiException::make('consent_required', 'CV tahlili uchun rozilik kerak.', 422, 'consent');
        }
        $file = $request->file('file');
        $hasText = $request->has('text') && $request->input('text') !== null;
        if (($file !== null) === $hasText) {
            throw ValidationException::withMessages(['file' => 'Fayl yoki matndan faqat bittasini yuboring.']);
        }
        if ($hasText) {
            Validator::make($request->all(), ['text' => ['string', 'min:200', 'max:30000']])->validate();
            $meta = ['name' => 'text', 'size' => mb_strlen($request->input('text')), 'type' => 'text'];
        } else {
            $meta = $this->inspectFile($file);
        }

        // cheap refusals first: nothing is reserved, stored or queued
        $gate->assertEnabled();
        if (config('queue.default') === 'sync' && ! config('profile.cv.allow_sync_queue')) {
            throw ProfileApiException::make('provider_unavailable', 'CV tahlili navbati sozlanmagan.', 503);
        }
        $gate->assertNewAccountIp($user, $request);
        if (AiJob::where('profile_id', $profile->id)->where('kind', 'cv')->whereIn('status', AiJob::ACTIVE)->exists()) {
            throw ProfileApiException::make('cv_busy', 'Oldingi CV hali tahlil qilinmoqda.', 409);
        }

        $jobId = (string) Str::uuid();
        $disk = Storage::disk(config('profile.storage_disk'));
        $path = null;
        $encrypted = null;
        if ($file) {
            $path = "profile-cv/{$profile->id}/$jobId";
            $disk->putFileAs("profile-cv/{$profile->id}", $file, $jobId); // private disk, never a URL
        } else {
            [$masked] = Masker::mask($request->input('text'));
            $encrypted = Crypt::encryptString($masked);
        }

        try {
            $message = DB::transaction(function () use ($user, $profile, $jobId, $path, $encrypted, $meta, $quota, $gate) {
                $quota->reserve($user, 'files', $jobId, (int) config('profile.ai.reservation_cv_minutes'));
                $msg = ProfileMessage::create([
                    'profile_id' => $profile->id, 'role' => 'user', 'kind' => 'file', 'status' => 'pending', 'file_meta' => $meta, 'job_id' => $jobId, 'created_at' => now(),
                ]);
                // ON CONFLICT DO NOTHING on the partial unique index: the database answers cv_busy without aborting the PG transaction
                $inserted = DB::table('ai_jobs')->insertOrIgnore([
                    'id' => $jobId, 'profile_id' => $profile->id, 'user_id' => $user->id, 'kind' => 'cv', 'status' => 'queued', 'stage' => 'queued',
                    'model' => config('profile.ai.cv_model'), 'input_encrypted' => $encrypted, 'message_id' => $msg->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($inserted === 0) {
                    throw ProfileApiException::make('cv_busy', 'Oldingi CV hali tahlil qilinmoqda.', 409);
                }
                $gate->assertWithinDailyCalls();
                DB::table('profile_assets')->insert([
                    'id' => $jobId, 'profile_id' => $profile->id, 'type' => 'cv', 'original_name' => $meta['name'], 'mime' => $meta['type'], 'size' => $meta['size'],
                    'status' => 'uploaded', 'storage_path' => $path, 'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now(),
                ]);

                return $msg;
            });
        } catch (\Throwable $e) {
            if ($path) {
                $disk->delete($path);
            }
            throw $e;
        }

        $request->attributes->set('idempotency.ref', ['type' => 'cv_job', 'job_id' => $jobId, 'user_message_id' => $message->id]);
        try {
            // sync queue (dev/tests) runs it right here; the pipeline itself never throws
            app(Dispatcher::class)->dispatch(new ProcessCvJob($jobId, $locale));
        } catch (\Throwable $e) {
            // queue backend down: nothing will ever run this job, so close it now (job failed, quota back, file gone)
            app(CvPipeline::class)->abort($jobId, 'provider_unavailable');
            \Illuminate\Support\Facades\Log::error('profile cv dispatch failed', ['job' => $jobId, 'exception' => get_class($e)]);
            throw ProfileApiException::make('provider_unavailable', 'CV navbatiga qo\'shib bo\'lmadi. Keyinroq urinib ko\'ring.', 503);
        }

        return $this->response($request, $profile, AiJob::findOrFail($jobId), ProfileMessage::findOrFail($message->id), $chat, $jobs, $quota);
    }

    public function response(Request $request, Profile $profile, AiJob $job, ProfileMessage $msg, ChatPresenter $chat, JobPresenter $jobs, QuotaService $quota): JsonResponse
    {
        $profile = Profile::findOrFail($profile->id);

        return response()->json(['data' => [
            'job' => $jobs->short($job),
            'user_message' => $chat->message($msg, $profile),
            'quota' => $quota->snapshot($request->user()),
        ]], 202);
    }

    /** @return array{name:string,size:int,type:string} @throws ProfileApiException 413/415 */
    private function inspectFile(UploadedFile $file): array
    {
        $max = (int) config('profile.cv.max_upload_mb') * 1024 * 1024;
        if (! $file->isValid()) {
            $tooBig = in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            throw $tooBig ? ProfileApiException::make('file_too_large', 'Fayl 10 MB dan katta.', 413)
                : ProfileApiException::make('file_unreadable', 'Fayl yuklanmadi.', 422);
        }
        if ($file->getSize() > $max) {
            throw ProfileApiException::make('file_too_large', 'Fayl 10 MB dan katta.', 413);
        }
        $type = CvExtractor::sniff($file->getRealPath());
        if ($type === null) {
            throw ProfileApiException::make('unsupported_type', 'Fayl turi qo\'llab-quvvatlanmaydi (PDF, DOCX, TXT, JPG, PNG).', 415);
        }
        $name = preg_replace('/[\p{C}\/\\\\]+/u', '', (string) $file->getClientOriginalName());
        $name = mb_substr(Masker::mask($name)[0] ?: 'cv', 0, 120); // file name is shown in chat history: no passport numbers

        return ['name' => $name, 'size' => (int) $file->getSize(), 'type' => $type];
    }
}
