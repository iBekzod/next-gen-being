<?php

namespace Tests\Feature;

use App\Livewire\AdvancedSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class AdvancedSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_filters_panel_still_toggles(): void
    {
        Livewire::test(AdvancedSearch::class)
            ->call('toggleFilters')
            ->assertSet('showFilters', true);
    }

    public function test_client_cannot_write_show_filters(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(AdvancedSearch::class)->set('showFilters', ['x']);
    }
}
