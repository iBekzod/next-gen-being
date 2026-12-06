<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
@foreach ($entries as $entry)
    <url>
        <loc>{{ e($entry['loc']) }}</loc>
        @if (!empty($entry['lastmod']))
            <lastmod>{{ $entry['lastmod'] }}</lastmod>
        @endif
        @if (!empty($entry['changefreq']))
            <changefreq>{{ $entry['changefreq'] }}</changefreq>
        @endif
        @if (!empty($entry['priority']))
            <priority>{{ $entry['priority'] }}</priority>
        @endif
        @foreach (($entry['alternates'] ?? []) as $alt)
            <xhtml:link rel="alternate" hreflang="{{ $alt['hreflang'] }}" href="{{ e($alt['href']) }}"/>
        @endforeach
    </url>
@endforeach
</urlset>
