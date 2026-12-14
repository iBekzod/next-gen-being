<?php

namespace Tests\Feature;

use App\Livewire\AdvancedSearch;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdvancedSearchProbeTest extends TestCase
{
    public function test_array_for_scalar_property_is_rejected_with_400(): void
    {
        try {
            (new AdvancedSearch)->updating('isPremium', ['1']);
            $this->fail('Expected a 400 response');
        } catch (HttpException $e) {
            $this->assertSame(400, $e->getStatusCode());
        }
    }

    public function test_valid_updates_pass(): void
    {
        $component = new AdvancedSearch;
        $component->updating('isPremium', true);
        $component->updating('selectedTags', ['1']);

        $this->addToAssertionCount(1);
    }
}
