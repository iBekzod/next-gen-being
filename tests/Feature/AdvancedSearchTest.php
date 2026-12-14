<?php

namespace Tests\Feature;

use App\Livewire\AdvancedSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdvancedSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_array_payloads_are_coerced_instead_of_throwing(): void
    {
        Livewire::test(AdvancedSearch::class)
            ->set('contentType', ['article'])
            ->set('engagement', [])
            ->set('minViews', ['10'])
            ->set('selectedTags', 'abc')
            ->assertSet('contentType', 'article')
            ->assertSet('engagement', '')
            ->assertSet('minViews', 10)
            ->assertSet('selectedTags', ['abc'])
            ->assertOk();
    }
}
