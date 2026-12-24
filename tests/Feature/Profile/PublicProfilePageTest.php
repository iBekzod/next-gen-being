<?php

namespace Tests\Feature\Profile;

use App\Domain\Profile\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

/** Minimal SSR slice of /{slug}: server-rendered HTML, no JS, escaped, contacts only when owner allowed. */
class PublicProfilePageTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
    }

    private function published(array $data, array $theme = [], string $slug = 'ada-l'): Profile
    {
        $u = User::factory()->create();
        $id = $this->api('POST', '/profiles', ['slug' => $slug], $this->bearer($u))->json('data.id');
        Profile::whereKey($id)->update(['status' => 'published', 'published_at' => now(),
            'data_json' => json_encode($data), 'theme_json' => json_encode($theme)]);

        return Profile::find($id);
    }

    private function page(string $slug)
    {
        return $this->get('https://profile.nextgenbeing.com/'.$slug);
    }

    public function test_renders_server_side_html_with_escaped_content(): void
    {
        $this->published(['name' => 'Ada <script>alert(1)</script> Lovelace', 'role' => 'Engineer', 'bio' => "Line1\nLine2",
            'skills' => ['PHP', 'Go'], 'links' => [['label' => 'Bad', 'url' => 'javascript:alert(1)'], ['label' => 'Site', 'url' => 'https://example.com']]]);
        $r = $this->page('ada-l')->assertOk();
        $this->assertStringContainsString('text/html', $r->headers->get('Content-Type'));
        $html = $r->getContent();
        $this->assertStringContainsString('Ada &lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('Engineer', $html);
        $this->assertStringContainsString('https://example.com', $html);
        $this->assertStringContainsString('name="viewport"', $html);
    }

    public function test_contacts_hidden_by_default_and_shown_only_when_public(): void
    {
        $p = $this->published(['name' => 'Ada', 'contacts' => ['email' => 'ada@secret.test', 'phone' => '+998901112233']]);
        $this->assertStringNotContainsString('ada@secret.test', $this->page('ada-l')->getContent());
        $this->assertStringNotContainsString('+998901112233', $this->page('ada-l')->getContent());
        $p->update(['theme_json' => ['privacy' => ['contact_visibility' => 'public']]]);
        $this->assertStringContainsString('ada@secret.test', $this->page('ada-l')->getContent());
    }

    public function test_noindex_unless_owner_allows_indexing(): void
    {
        $p = $this->published(['name' => 'Ada']);
        $this->assertStringContainsString('noindex', (string) $this->page('ada-l')->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('noindex', $this->page('ada-l')->getContent());
        $p->update(['theme_json' => ['privacy' => ['index_allowed' => true]]]);
        $r = $this->page('ada-l')->assertOk();
        $this->assertStringNotContainsString('noindex', (string) $r->headers->get('X-Robots-Tag'));
        $this->assertStringNotContainsString('noindex', $r->getContent());
    }

    public function test_draft_is_404(): void
    {
        $p = $this->published(['name' => 'Ada']);
        Profile::whereKey($p->id)->update(['status' => 'draft']);
        $this->page('ada-l')->assertNotFound();
    }
}
