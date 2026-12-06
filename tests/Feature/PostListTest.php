<?php

namespace Tests\Feature;

use App\Livewire\PostList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PostListTest extends TestCase
{
    use RefreshDatabase;

    public function test_array_updates_are_coerced_instead_of_throwing(): void
    {
        Livewire::test(PostList::class)
            ->set('search', [['laravel']])
            ->set('category', ['news'])
            ->set('selectedTag', [])
            ->set('sortBy', ['nested' => ['oldest']])
            ->set('contentType', [])
            ->assertSet('search', 'laravel')
            ->assertSet('category', 'news')
            ->assertSet('selectedTag', '')
            ->assertSet('sortBy', 'oldest')
            ->assertSet('contentType', '')
            ->assertOk();
    }

    public function test_array_query_string_values_are_coerced(): void
    {
        Livewire::withQueryParams(['q' => ['laravel'], 'cat' => [['news']], 'sort' => ['oldest']])
            ->test(PostList::class)
            ->assertSet('search', 'laravel')
            ->assertSet('category', 'news')
            ->assertSet('sortBy', 'oldest')
            ->assertOk();
    }
}
