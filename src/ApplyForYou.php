<?php

/*
 * This file is part of nwnuyhs/flarum-for-you.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

namespace Nwnuyhs\ForYou;

use Flarum\Api\Context;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\SearchCriteria;
use Flarum\User\User;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * GET /api/discussions?sort=forYou — the 推荐 list, ranked by Ranker.
 *
 * A search mutator: by the time it runs the query holds every filter (a tag
 * page's tag, hidden tags …) and the page asked for. The first page builds a
 * new batch for the reader — a refresh, where what was just shown goes
 * further down; later pages of the same scroll read the batch kept in the
 * cache, so nothing repeats or goes missing while scrolling.
 */
class ApplyForYou
{
    public const SORT = 'forYou';

    /** how long a batch stays for scrolling further down */
    private const BATCH_TTL = 1800;

    /** who is asking, from the index endpoint's before hook (guests by browser session) */
    private static ?string $viewer = null;

    public function __construct(
        private readonly Ranker $ranker,
        private readonly Impressions $impressions,
        private readonly Pins $pins,
        private readonly Cache $cache,
    ) {
    }

    public static function remember(Context $context): void
    {
        $actor = $context->getActor();

        if (! $actor->isGuest()) {
            self::$viewer = 'u:'.$actor->id;

            return;
        }

        $session = $context->request->getAttribute('session');
        $id = $session && method_exists($session, 'getId') ? (string) $session->getId() : '';
        self::$viewer = 's:'.sha1($id !== '' ? $id : 'guest');
    }

    public function __invoke(DatabaseSearchState $state, SearchCriteria $criteria): void
    {
        if (! $criteria->sort || ! array_key_exists(self::SORT, $criteria->sort)) {
            return;
        }

        $query = $state->getQuery()->getQuery();

        // the searcher ordered by a column called for_you: take that away
        $query->orders = null;
        $query->bindings['order'] = [];

        // a search keeps its relevance order
        if ($criteria->isFulltext()) {
            return;
        }

        $actor = $criteria->actor;
        $viewer = $actor->isGuest() ? (self::$viewer ?? 's:guest') : 'u:'.$actor->id;

        $candidates = clone $query;
        $candidates->limit = null;
        $candidates->offset = null;

        $offset = max(0, $criteria->offset);
        $key = 'nwnuyhs-for-you.batch.'.sha1($viewer.'|'.$candidates->toSql().'|'.serialize($candidates->getBindings()));
        $kept = $offset > 0 ? $this->cache->get($key) : null;

        if (is_array($kept)) {
            $ranked = $kept;
        } else {
            $ranked = $this->ranker->rank($candidates, $actor, $viewer, $this->pins->of($candidates, $state, $actor));
            $this->cache->put($key, $ranked, self::BATCH_TTL);
        }

        if (! $ranked) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn('discussions.id', $ranked);
        $query->orderByRaw(
            'case '.$query->getGrammar()->wrap('discussions.id').' '.implode(' ', array_fill(0, count($ranked), 'when ? then ?')).' end',
            array_merge(...array_map(fn ($id, $i) => [$id, $i], $ranked, array_keys($ranked)))
        );

        // what this page shows: the next refresh puts other discussions first
        $this->impressions->record($viewer, array_slice($ranked, $offset, $criteria->limit ?? 20));
    }
}
