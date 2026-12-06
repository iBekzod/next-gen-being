<?php

namespace Tests\Feature;

use App\Livewire\PostList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PostListInputTest extends TestCase
{
    use RefreshDatabase;

    public function test_array_updates_are_coerced_to_strings(): void
    {
        Livewire::test(PostList::class)
            ->set('search', ['laravel'])
            ->set('category', [['php']])
            ->set('selectedTag', [])
            ->set('sortBy', ['nested' => ['oldest']])
            ->set('contentType', ['free'])
            ->set('showFilters', ['1'])
            ->assertSet('search', 'laravel')
            ->assertSet('category', 'php')
            ->assertSet('selectedTag', '')
            ->assertSet('sortBy', 'oldest')
            ->assertSet('contentType', 'free')
            ->assertSet('showFilters', true)
            ->assertOk();
    }

    public function test_array_query_string_does_not_crash(): void
    {
        Livewire::withQueryParams(['cat' => ['php'], 'q' => [['x']]])
            ->test(PostList::class)
            ->assertSet('category', 'php')
            ->assertSet('search', 'x')
            ->assertOk();
    }
}
