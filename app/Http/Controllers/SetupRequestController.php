<?php

namespace App\Http\Controllers;

use App\Models\MarketplaceListing;
use App\Services\Telemetry\TelegramTransport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Done-for-you setup lead: validate and forward to the owner's Telegram.
 * Takes no payment and creates no purchase.
 */
class SetupRequestController extends Controller
{
    public function __invoke(Request $request, MarketplaceListing $listing): RedirectResponse
    {
        abort_unless($listing->status === 'published', 404);
        abort_unless(in_array($listing->slug, config('setup_service.slugs', []), true), 404);

        $back = redirect()->to(route('marketplace.show', $listing).'#setup');

        // Honeypot: people never see this field, bots fill it.
        if ($request->filled('website')) {
            return $back;
        }

        $lead = $request->validateWithBag('setup', [
            'business' => 'required|string|max:120',
            'contact' => 'required|string|max:160',
            'deadline' => 'required|string|max:80',
        ]);

        $transport = new TelegramTransport(
            token: config('telemetry.telegram.token'),
            chatId: config('telemetry.telegram.chat_id'),
            topicId: config('setup_service.topic_id'),
        );

        $sent = $transport->send(implode("\n", [
            '<b>NextGenBeing: setup request</b>',
            'Template: '.e($listing->slug),
            'Business: '.e($lead['business']),
            'Contact: '.e($lead['contact']),
            'Deadline: '.e($lead['deadline']),
        ]));

        if (! $sent) {
            // Keep the lead recoverable and never claim it arrived.
            Log::warning('Setup request not delivered', ['listing' => $listing->slug] + $lead);

            return $back->withInput()->with('setup_error', 'We could not send your request. Please try again in a few minutes.');
        }

        return $back->with('setup_success', 'Request received. We will reply to the contact you gave.');
    }
}
