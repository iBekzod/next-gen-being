<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * #636: uydirma "10,000+" da'volari va statik 5 yulduz qaytib kelmasin.
 */
class NoFabricatedSocialProofTest extends TestCase
{
    public function test_views_have_no_fabricated_member_counts_or_static_stars(): void
    {
        $root = dirname(__DIR__, 2).'/resources/views';
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        $bad = [];
        foreach ($it as $f) {
            if (! $f->isFile() || ! str_ends_with($f->getFilename(), '.blade.php')) {
                continue;
            }
            $s = file_get_contents($f->getPathname());
            if (preg_match('/\b\d{1,3}(,\d{3})+\+?\s+(premium\s+)?(developers|members|subscribers|readers)/i', $s)
                || preg_match('/@for\(\$i = 0; \$i < 5; \$i\+\+\)/', $s)) {
                $bad[] = $f->getPathname();
            }
        }
        $this->assertSame([], $bad, 'Fabricated social proof found');
    }
}
