<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Built-in documentation shipped with Nodexa under resources/docs.
 *
 * - resources/docs/admin: the admin guide, read straight from the files so it
 *   always matches the installed version.
 * - resources/docs/customer: customer articles, installed into the Vidensbase
 *   (knowledgebase) where admins can edit them like any other article.
 */
final class DocsLibrary
{
    /** @return array<string, array{slug: string, title: string, icon: string, order: int, body: string}> */
    public static function adminPages(): array
    {
        $pages = [];
        foreach (glob(resource_path('docs/admin/*.md')) ?: [] as $file) {
            [$meta, $body] = self::parse((string) file_get_contents($file));
            $slug = basename($file, '.md');
            $pages[$slug] = ['slug' => $slug, 'title' => $meta['title'] ?? $slug, 'icon' => $meta['icon'] ?? 'fa-book', 'order' => (int) ($meta['order'] ?? 100), 'body' => $body];
        }
        uasort($pages, fn ($a, $b) => [$a['order'], $a['title']] <=> [$b['order'], $b['title']]);

        return $pages;
    }

    /** @return array{0: array<string, string>, 1: string} front matter and body */
    public static function parse(string $source): array
    {
        $source = str_replace("\r\n", "\n", $source);
        $meta = [];
        if (preg_match('/^---\n(.*?)\n---\n?(.*)$/s', $source, $m)) {
            foreach (explode("\n", $m[1]) as $line) {
                if (preg_match('/^([a-z_]+):\s*(.*)$/', trim($line), $kv)) {
                    $meta[$kv[1]] = trim($kv[2]);
                }
            }
            $source = $m[2];
        }

        return [$meta, trim($source) . "\n"];
    }

    /**
     * Installs the customer docs into the knowledgebase. Categories and
     * articles that already exist (by slug) are left untouched, so admin
     * edits survive updates. Returns the number of new articles.
     */
    public static function installCustomerDocs(): int
    {
        if (!Schema::hasTable('knowledgebase_articles') || !Schema::hasTable('knowledgebase_categories')) {
            return 0;
        }
        $dir = resource_path('docs/customer');
        $categories = json_decode((string) @file_get_contents($dir . '/_categories.json'), true) ?: [];
        $ids = [];
        $sort = (int) DB::table('knowledgebase_categories')->max('sort_order');
        foreach ($categories as $i => $c) {
            $id = DB::table('knowledgebase_categories')->where('slug', $c['slug'])->value('id');
            if (!$id) {
                $id = DB::table('knowledgebase_categories')->insertGetId([
                    'name' => $c['name'], 'slug' => $c['slug'], 'description' => $c['description'] ?? null,
                    'icon' => $c['icon'] ?? '📚', 'sort_order' => $sort + $i + 1, 'published' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $ids[$c['slug']] = $id;
        }
        $added = 0;
        foreach (glob($dir . '/*.md') ?: [] as $file) {
            [$meta, $body] = self::parse((string) file_get_contents($file));
            $slug = $meta['slug'] ?? basename($file, '.md');
            if (!isset($ids[$meta['category'] ?? '']) || DB::table('knowledgebase_articles')->where('slug', $slug)->exists()) {
                continue;
            }
            DB::table('knowledgebase_articles')->insert([
                'category_id' => $ids[$meta['category']], 'author_id' => null,
                'title' => $meta['title'] ?? $slug, 'slug' => $slug, 'summary' => $meta['summary'] ?? null,
                'content' => $body, 'published' => true, 'featured' => ($meta['featured'] ?? '') === 'true',
                'views' => 0, 'sort_order' => (int) ($meta['order'] ?? 0), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $added++;
        }

        return $added;
    }
}
