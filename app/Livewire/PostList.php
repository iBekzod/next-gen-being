<?php

namespace App\Livewire;

use App\Livewire\Concerns\CoercesTextInput;
use App\Models\Post;
use App\Models\Category;
use App\Models\Tag;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Url;
use Livewire\Attributes\Computed;

class PostList extends Component
{
    use CoercesTextInput;
    use WithPagination;

    // Untyped on purpose: crafted requests (update payload or ?cat[]=x) can send
    // arrays, and a typed property would throw a TypeError (500).
    #[Url(as: 'q')]
    public $search = '';

    #[Url(as: 'cat')]
    public $category = '';

    #[Url(as: 'tag')]
    public $selectedTag = '';

    #[Url(as: 'sort')]
    public $sortBy = 'latest';

    #[Url(as: 'type')]
    public $contentType = 'all';

    public $showFilters = false;

    protected $queryString = [
        'search' => ['except' => '', 'as' => 'q'],
        'category' => ['except' => '', 'as' => 'cat'],
        'selectedTag' => ['except' => '', 'as' => 'tag'],
        'sortBy' => ['except' => 'latest', 'as' => 'sort'],
        'contentType' => ['except' => 'all', 'as' => 'type'],
    ];

    public function mount(): void
    {
        // Values filled from the query string never pass through updated* hooks.
        $this->search = self::toText($this->search);
        $this->category = self::toText($this->category);
        $this->selectedTag = self::toText($this->selectedTag);
        $this->sortBy = self::toText($this->sortBy, 'latest');
        $this->contentType = self::toText($this->contentType, 'all');
    }

    public function updatedSearch($value): void
    {
        $this->search = self::toText($value);
    }

    public function updatedCategory($value): void
    {
        $this->category = self::toText($value);
    }

    public function updatedSelectedTag($value): void
    {
        $this->selectedTag = self::toText($value);
    }

    public function updatedSortBy($value): void
    {
        $this->sortBy = self::toText($value, 'latest');
    }

    public function updatedContentType($value): void
    {
        $this->contentType = self::toText($value, 'all');
    }

    public function updatedShowFilters($value): void
    {
        $this->showFilters = (bool) self::toText($value);
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingCategory()
    {
        $this->resetPage();
    }

    public function updatingSelectedTag()
    {
        $this->resetPage();
    }

    public function updatingContentType()
    {
        $this->resetPage();
    }

    public function clearFilters()
    {
        $this->reset(['search', 'category', 'selectedTag', 'sortBy', 'contentType']);
        $this->resetPage();
    }

    #[Computed]
    public function posts()
    {
        $query = Post::published()
            ->with(['author', 'category', 'tags'])
            ->withCount(['likes', 'comments' => fn($q) => $q->approved()]);

        // /ru and /uz list only the posts that have a published translation.
        if (\App\Support\I18n::active()) {
            $query->whereIn('posts.id', array_keys(\App\Support\I18n::meta(app()->getLocale())) ?: [0]);
        }

        // Search
        if ($this->search) {
            $query->where(function ($q) {
                $q->where('title', 'like', '%' . $this->search . '%')
                  ->orWhere('excerpt', 'like', '%' . $this->search . '%')
                  ->orWhere('content', 'like', '%' . $this->search . '%');
            });
        }

        // Category filter
        if ($this->category) {
            $query->whereHas('category', fn($q) => $q->where('slug', $this->category));
        }

        // Tag filter
        if ($this->selectedTag) {
            $query->whereHas('tags', fn($q) => $q->where('slug', $this->selectedTag));
        }

        // Content type filter
        if ($this->contentType === 'premium') {
            $query->where('is_premium', true);
        } elseif ($this->contentType === 'free') {
            $query->where('is_premium', false);
        }

        // Sorting
        match ($this->sortBy) {
            'popular' => $query->orderByDesc('views_count')->orderByDesc('likes_count'),
            'trending' => $query->where('published_at', '>=', now()->subDays(7))
                               ->orderByDesc('views_count'),
            'oldest' => $query->orderBy('published_at'),
            default => $query->orderByDesc('published_at'),
        };

        return $query->paginate(12);
    }

    #[Computed]
    public function availableCategories()
    {
        return Category::active()
            ->withCount('publishedPosts')
            ->whereHas('publishedPosts') 
            ->orderByDesc('published_posts_count')
            ->get();
    }

    #[Computed]
    public function popularTags()
    {
        return Tag::active()
            ->popular(20)
            ->get();
    }

    #[Computed]
    public function featuredPosts()
    {
        return Post::published()
            ->featured()
            ->with(['author', 'category'])
            ->limit(3)
            ->get();
    }

    public function render()
    {
        return view('livewire.post-list');
    }
}
