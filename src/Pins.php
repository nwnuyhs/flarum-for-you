<?php

/*
 * This file is part of nwnuyhs/flarum-for-you.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

namespace Nwnuyhs\ForYou;

use DateTime;
use Flarum\Extension\ExtensionManager;
use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\RefineFilterInterface;
use Flarum\Search\Filter\WindowFilterInterface;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Tags\Search\Filter\TagFilter;
use Flarum\User\User;
use Illuminate\Database\Query\Builder;

/**
 * The pinned discussions that open a For you list, by flarum/sticky's own
 * rules (its PinStickiedDiscussionsToTop only pins in the default sort): all
 * of them on a tag page; on the home page none, the unread ones or all, as
 * set in flarum/sticky's settings.
 */
class Pins
{
    public function __construct(
        private readonly ExtensionManager $extensions,
        private readonly SettingsRepositoryInterface $settings,
    ) {
    }

    /**
     * @param Builder $query the list query (visibility and filters applied) without order or paging
     * @return int[] discussion ids, the latest activity first
     */
    public function of(Builder $query, DatabaseSearchState $state, User $actor): array
    {
        if (! $this->extensions->isEnabled('flarum-sticky')) {
            return [];
        }

        // filters that only narrow the list down (muted tags …) leave it the list it was
        $filters = array_values(array_filter(
            $state->getActiveFilters(),
            fn ($filter) => ! $filter instanceof RefineFilterInterface || $filter instanceof WindowFilterInterface
        ));
        $onTagPage = count($filters) === 1 && $filters[0] instanceof TagFilter;

        if ($filters && ! $onTagPage) {
            return [];
        }

        $pins = (clone $query)->where('discussions.is_sticky', true);

        if (! $onTagPage) {
            if (! $this->settings->get('flarum-sticky.pin_sticky_on_all_discussions', true)) {
                return [];
            }

            if ($this->settings->get('flarum-sticky.only_sticky_unread_discussions')) {
                $this->unread($pins, $actor);
            }
        }

        return $pins->orderByDesc('discussions.last_posted_at')
            ->pluck('discussions.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function unread(Builder $pins, User $actor): void
    {
        $pins->where('discussions.last_posted_at', '>', $actor->marked_all_as_read_at ?: (new DateTime('@0'))->format('Y-m-d H:i:s'))
            ->whereNotExists(fn (Builder $read) => $read->selectRaw('1')
                ->from('discussion_user as pin_read')
                ->whereColumn('pin_read.discussion_id', 'discussions.id')
                ->where('pin_read.user_id', (int) $actor->id)
                ->whereColumn('pin_read.last_read_post_number', '>=', 'discussions.last_post_number'));
    }
}
