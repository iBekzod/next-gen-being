<?php

namespace App\Support;

/**
 * Livewire reads the update payload without validating it, so a malformed one
 * (usually a bot probe) crashes with "array offset on null" and a 500. The real
 * Livewire client always sends this shape; anything else is a bad request.
 * The checksum itself is still verified by Livewire.
 */
class LivewirePayloadGuard
{
    public static function check(mixed $components): void
    {
        abort_unless(is_array($components), 400);

        foreach ($components as $component) {
            abort_unless(
                is_array($component)
                    && is_string($component['snapshot'] ?? null)
                    && is_array($component['updates'] ?? null)
                    && is_array($component['calls'] ?? null),
                400,
            );

            $snapshot = json_decode($component['snapshot'], true);

            abort_unless(
                is_array($snapshot)
                    && is_array($snapshot['data'] ?? null)
                    && is_string($snapshot['memo']['name'] ?? null)
                    && is_string($snapshot['memo']['id'] ?? null)
                    && is_string($snapshot['checksum'] ?? null),
                400,
            );
        }
    }
}
