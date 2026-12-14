<?php

namespace Tests\Feature;

use App\Livewire\NewsletterSubscribe;
use App\Services\Telemetry\ErrorReporter;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportFileUploads\MissingFileUploadsTraitException;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\CorruptComponentPayloadException;
use Tests\TestCase;

class LivewireProbeResponsesTest extends TestCase
{
    public function test_upload_probe_on_component_without_uploads_throws_missing_trait(): void
    {
        $this->expectException(MissingFileUploadsTraitException::class);

        Livewire::test(NewsletterSubscribe::class)->call('_startUpload', 'email', [['name' => 'x.php']], false);
    }

    public function test_upload_probe_is_400_and_not_reported(): void
    {
        $this->withoutVite();

        $this->assertProbeIs400AndIgnored(new MissingFileUploadsTraitException(new NewsletterSubscribe));
    }

    public function test_unknown_method_probe_is_400_and_not_reported(): void
    {
        $this->withoutVite();

        $this->assertProbeIs400AndIgnored(new MethodNotFoundException('_xNonExist'));
    }

    public function test_corrupt_snapshot_is_419_and_not_reported(): void
    {
        $this->withoutVite();

        $handler = app(ExceptionHandler::class);
        $e = new CorruptComponentPayloadException;

        $this->assertSame(419, $handler->render(request(), $e)->getStatusCode());

        $mapped = (fn () => $this->mapException($e))->call($handler);
        $this->assertFalse(app(ErrorReporter::class)->shouldReport($mapped));
    }

    public function test_array_into_string_property_probe_is_400_and_not_reported(): void
    {
        $this->withoutVite();

        $component = new class extends \Livewire\Component
        {
            public string $value = '';

            public function render()
            {
                return '<div></div>';
            }
        };

        try {
            Livewire::test($component)->set('value', ['x']);
            $this->fail('Expected a TypeError');
        } catch (\TypeError $e) {
            $this->assertProbeIs400AndIgnored($e);
        }
    }

    public function test_type_error_from_application_code_is_still_reported(): void
    {
        $handler = app(ExceptionHandler::class);
        $e = new \TypeError('Cannot assign array to property App\Livewire\AdvancedSearch::$engagement of type string');

        $mapped = (fn () => $this->mapException($e))->call($handler);

        $this->assertSame($e, $mapped);
        $this->assertTrue(app(ErrorReporter::class)->shouldReport($mapped));
    }

    private function assertProbeIs400AndIgnored(\Throwable $e): void
    {
        $handler = app(ExceptionHandler::class);
        $response = $handler->render(request(), $e);

        $this->assertSame(400, $response->getStatusCode());

        // What the handler actually reports is the mapped exception.
        $mapped = (fn () => $this->mapException($e))->call($handler);
        $this->assertFalse(app(ErrorReporter::class)->shouldReport($mapped));
    }
}
