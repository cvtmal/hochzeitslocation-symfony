<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The footer's hub region links (#66), kept in `cache.landing_pages` so every page, the error
 * pages included, renders them without a query (#16's ErrorPagesQueryFreeTest).
 * LandingPageQuery::regions() writes the item when the list changed; it never expires. A cold
 * pool renders nothing.
 */
final class LandingFooter
{
    public const KEY = 'footer_hubs';

    public function __construct(
        #[Autowire(service: 'cache.landing_pages')]
        private readonly CacheItemPoolInterface $pool,
    ) {
    }

    /**
     * @param list<LandingPageView> $hubs
     */
    public function store(array $hubs): void
    {
        $value = array_map(
            static fn (LandingPageView $page): array => ['name' => $page->name, 'slug' => $page->slug],
            $hubs,
        );

        try {
            $item = $this->pool->getItem(self::KEY);
            if ($item->isHit() && $item->get() === $value) {
                return;
            }
            $this->pool->save($item->set($value));
        } catch (\Throwable) {
            // A cache failure must never fail a page; the footer shows the old list or none.
        }
    }

    /**
     * @return list<array{name: string, slug: string}> in stored order (by name)
     */
    public function hubs(): array
    {
        try {
            $item = $this->pool->getItem(self::KEY);
            $stored = $item->isHit() ? $item->get() : [];
        } catch (\Throwable) {
            return [];
        }

        $hubs = [];
        foreach (\is_array($stored) ? $stored : [] as $entry) {
            if (\is_array($entry) && \is_string($entry['name'] ?? null) && \is_string($entry['slug'] ?? null)) {
                $hubs[] = ['name' => $entry['name'], 'slug' => $entry['slug']];
            }
        }

        return $hubs;
    }
}
