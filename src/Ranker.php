<?php

/*
 * This file is part of nwnuyhs/flarum-for-you.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

namespace Nwnuyhs\ForYou;

use Carbon\Carbon;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/**
 * Ranks the discussions a list query would return for one reader, the way
 * X's "For You" timeline does (github.com/xai-org/x-algorithm), scaled down to
 * a forum and to counts instead of a model's predictions:
 *
 *  1. candidates: the most recently active discussions the list can show,
 *     plus the most replied-to older ones (evergreen);
 *  2. filters: the reader's own discussions, discussions they ignore, tags
 *     they hide or ignore;
 *  3. a value score: a weighted sum of what people did with the discussion —
 *     replies, likes, bookmarks, views, and the author replying back — with
 *     x-algorithm's weights (home-mixer/params/param.rs: reply 5.0, favorite
 *     0.708, share 2.118, click 0.274, reply between both sides 15.0);
 *  4. multipliers: freshness, a lift for discussions few have seen yet,
 *     in-network (followed members and tags) and the reader's own tag
 *     history, less for what they already read or were already shown;
 *  5. a little randomness, so each refresh brings a different set;
 *  6. author diversity: an author's second, third … discussion in the list
 *     counts less (x-algorithm's diversity multiplier, decay 0.5, floor 0.25);
 *  7. the reader's own discussion from the last hour goes first, newest
 *     first, as X puts the post you just sent at the top of your timeline.
 *     Older ones of their own stay out of their list.
 *
 * Pinned discussions (Pins) go before all of it, in the order given.
 */
class Ranker
{
    /** discussions kept per batch (infinite scroll pages through them) */
    public const LIST_SIZE = 300;

    /** most recently active candidates, and older evergreen ones */
    private const RECENT = 600;
    private const EVERGREEN = 100;

    // what people did with a discussion, per action
    private const W_REPLY = 5.0;
    private const W_LIKE = 0.708;
    private const W_BOOKMARK = 2.118;
    private const W_VIEW = 0.274;
    /** the author answering the people who replied: a real conversation */
    private const W_AUTHOR_REPLY = 15.0;
    private const MAX_AUTHOR_REPLIES = 3;

    /** freshness halves every 36 hours, down to a floor that keeps evergreen posts in play */
    private const HALF_LIFE_HOURS = 36;
    private const FRESHNESS_FLOOR = 0.05;

    /** few views yet and recent: shown more, so new posts get their chance */
    private const UNEXPLORED_VIEWS = 30;
    private const UNEXPLORED_HOURS = 96;
    private const UNEXPLORED_LIFT = 1.5;

    /** a reply in the last day: the conversation is going on */
    private const ACTIVE_LIFT = 1.25;

    private const FOLLOWED_AUTHOR = 1.6;
    private const FOLLOWED_TAG = 1.3;
    /** up to this much more for the tags the reader reads, posts and likes in most */
    private const TAG_AFFINITY = 0.8;

    private const READ_ALL = 0.3;
    private const NEW_REPLIES = 1.1;

    /** shown in an earlier batch: [within hours, multiplier] */
    private const SERVED = [[3, 0.05], [24, 0.3], [72, 0.7]];

    private const JITTER_MIN = 0.8;
    private const JITTER_RANGE = 0.45;

    private const DIVERSITY_DECAY = 0.5;
    private const DIVERSITY_FLOOR = 0.25;

    /** the reader's own new discussions go first for this long */
    private const OWN_NEW_MINUTES = 60;

    private static array $columns = [];

    public function __construct(private readonly ConnectionInterface $db, private readonly Impressions $impressions)
    {
    }

    /**
     * @param Builder $query the list query (visibility and filters applied) without order or paging
     * @param int[] $pins pinned discussions, first in the list unless the reader ignores or hides them
     * @return int[] discussion ids, best first
     */
    public function rank(Builder $query, User $actor, string $viewer, array $pins = []): array
    {
        $candidates = $this->candidates($query, $pins);
        if (! $candidates) {
            return [];
        }

        $ids = array_keys($candidates);
        $me = $actor->isGuest() ? null : (int) $actor->id;

        $tags = $this->tagsOf($ids);
        $likes = $this->likes($candidates);
        $bookmarks = $this->bookmarks($ids);
        $authorReplies = $this->authorReplies($ids);
        $served = $this->impressions->lastServed($viewer, $ids);

        $reader = $me ? $this->reader($me, $ids) : null;

        $now = Carbon::now();
        $scores = [];
        $ownNew = [];
        $pinned = array_fill_keys($pins, false);

        foreach ($candidates as $id => $d) {
            $discussionTags = $tags[$id] ?? [];

            $hidden = $reader && (
                ($reader['state'][$id]->subscription ?? null) === 'ignore'
                || array_intersect($discussionTags, $reader['hiddenTags'])
            );

            // also when it is the reader's own, or read
            if (isset($pinned[$id])) {
                $pinned[$id] = ! $hidden;
                continue;
            }

            if ($reader) {
                if ((int) $d->user_id === $me) {
                    $created = Carbon::parse($d->created_at, 'UTC');
                    if ($created->diffInMinutes($now, true) < self::OWN_NEW_MINUTES) {
                        $ownNew[$id] = $created->getTimestamp();
                    }
                    continue;
                }
                if ($hidden) continue;
            }

            $comments = max(0, (int) $d->comment_count);
            $authorAnswers = min($authorReplies[$id] ?? 0, self::MAX_AUTHOR_REPLIES);
            $replies = max(0, $comments - 1 - ($authorReplies[$id] ?? 0));
            $views = (int) ($d->views ?? 0);

            $value = self::W_REPLY * $replies
                + self::W_LIKE * ($likes[$id] ?? 0)
                + self::W_BOOKMARK * ($bookmarks[$id] ?? 0)
                + self::W_VIEW * $views
                + self::W_AUTHOR_REPLY * $authorAnswers;

            $score = 1 + log(1 + $value);

            $created = Carbon::parse($d->created_at, 'UTC');
            $ageHours = max(0, $created->diffInMinutes($now) / 60);
            $score *= max(0.5 ** ($ageHours / self::HALF_LIFE_HOURS), self::FRESHNESS_FLOOR);

            if ($views < self::UNEXPLORED_VIEWS && $ageHours < self::UNEXPLORED_HOURS) {
                $score *= self::UNEXPLORED_LIFT;
            }

            if ($replies > 0 && $d->last_posted_at && Carbon::parse($d->last_posted_at, 'UTC')->diffInHours($now) < 24) {
                $score *= self::ACTIVE_LIFT;
            }

            if ($reader) {
                if (isset($reader['authors'][(int) $d->user_id])) {
                    $score *= self::FOLLOWED_AUTHOR;
                }
                if (array_intersect($discussionTags, $reader['followedTags'])) {
                    $score *= self::FOLLOWED_TAG;
                }

                $affinity = 0.0;
                foreach ($discussionTags as $tag) {
                    $affinity = max($affinity, $reader['tagShare'][$tag] ?? 0.0);
                }
                $score *= 1 + self::TAG_AFFINITY * $affinity;

                $read = (int) ($reader['state'][$id]->last_read_post_number ?? 0);
                if ($read > 0) {
                    $score *= $read >= (int) $d->last_post_number ? self::READ_ALL : self::NEW_REPLIES;
                }
            }

            if (isset($served[$id])) {
                $hours = $served[$id]->diffInMinutes($now) / 60;
                foreach (self::SERVED as [$within, $factor]) {
                    if ($hours < $within) {
                        $score *= $factor;
                        break;
                    }
                }
            }

            $score *= self::JITTER_MIN + self::JITTER_RANGE * (mt_rand() / mt_getrandmax());

            $scores[$id] = $score;
        }

        arsort($scores);

        // author diversity: each further discussion by the same author counts less
        $seen = [];
        foreach ($scores as $id => $score) {
            $author = (int) $candidates[$id]->user_id;
            $k = $seen[$author] ?? 0;
            $seen[$author] = $k + 1;
            $scores[$id] = $score * ((1 - self::DIVERSITY_FLOOR) * self::DIVERSITY_DECAY ** $k + self::DIVERSITY_FLOOR);
        }

        arsort($scores);

        // what the reader just posted: on top, newest first
        arsort($ownNew);

        return array_slice(array_merge(array_keys(array_filter($pinned)), array_keys($ownNew), array_keys($scores)), 0, self::LIST_SIZE);
    }

    /** @return array<int, object> by id */
    private function candidates(Builder $query, array $pins): array
    {
        $columns = ['discussions.id', 'discussions.user_id', 'discussions.comment_count', 'discussions.created_at', 'discussions.last_posted_at', 'discussions.last_post_number', 'discussions.first_post_id'];
        if ($this->hasColumn('discussions', 'x_view_count')) {
            $columns[] = 'discussions.x_view_count as views';
        }

        $recent = (clone $query)->select($columns)->orderByDesc('discussions.last_posted_at')->limit(self::RECENT)->get();
        $evergreen = (clone $query)->select($columns)->orderByDesc('discussions.comment_count')->limit(self::EVERGREEN)->get();

        $all = [];
        // a pinned discussion can be too old and quiet for either
        $pinned = $pins ? (clone $query)->select($columns)->whereIn('discussions.id', $pins)->get() : [];

        foreach ($recent->concat($evergreen)->concat($pinned) as $row) {
            $all[(int) $row->id] = $row;
        }

        return $all;
    }

    /** @return array<int, int[]> tag ids by discussion */
    private function tagsOf(array $ids): array
    {
        if (! $this->hasTable('discussion_tag')) return [];

        $tags = [];
        foreach ($this->db->table('discussion_tag')->whereIn('discussion_id', $ids)->get(['discussion_id', 'tag_id']) as $row) {
            $tags[(int) $row->discussion_id][] = (int) $row->tag_id;
        }

        return $tags;
    }

    /** likes on each discussion's first post (flarum/likes) */
    private function likes(array $candidates): array
    {
        if (! $this->hasTable('post_likes')) return [];

        $byPost = [];
        foreach ($candidates as $id => $d) {
            if ($d->first_post_id) $byPost[(int) $d->first_post_id] = $id;
        }
        if (! $byPost) return [];

        $likes = [];
        foreach ($this->db->table('post_likes')->whereIn('post_id', array_keys($byPost))->groupBy('post_id')->selectRaw('post_id, count(*) as n')->get() as $row) {
            $likes[$byPost[(int) $row->post_id]] = (int) $row->n;
        }

        return $likes;
    }

    /** members who bookmarked the discussion (fof/bookmarks) */
    private function bookmarks(array $ids): array
    {
        if (! $this->hasColumn('discussion_user', 'bookmarked_at')) return [];

        return $this->db->table('discussion_user')
            ->whereIn('discussion_id', $ids)
            ->whereNotNull('bookmarked_at')
            ->groupBy('discussion_id')
            ->selectRaw('discussion_id, count(*) as n')
            ->pluck('n', 'discussion_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /** replies by the discussion's own author after the first post */
    private function authorReplies(array $ids): array
    {
        return $this->db->table('posts')
            ->join('discussions', 'discussions.id', '=', 'posts.discussion_id')
            ->whereIn('posts.discussion_id', $ids)
            ->whereColumn('posts.user_id', 'discussions.user_id')
            ->where('posts.number', '>', 1)
            ->where('posts.type', 'comment')
            ->whereNull('posts.hidden_at')
            ->groupBy('posts.discussion_id')
            ->selectRaw($this->db->getTablePrefix().'posts.discussion_id as id, count(*) as n')
            ->pluck('n', 'id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /**
     * What we know about a signed-in reader: whom and which tags they follow
     * or hide, how much of their reading, posting and liking happens in each
     * tag, and how far they have read each candidate.
     */
    private function reader(int $me, array $ids): array
    {
        $authors = [];
        if ($this->hasTable('user_followers')) {
            foreach ($this->db->table('user_followers')->where('user_id', $me)->pluck('followed_user_id') as $id) {
                $authors[(int) $id] = true;
            }
        }

        $followedTags = [];
        $hiddenTags = [];
        if ($this->hasTable('tag_user')) {
            $hasSubscription = $this->hasColumn('tag_user', 'subscription');
            $hasHidden = $this->hasColumn('tag_user', 'is_hidden');
            foreach ($this->db->table('tag_user')->where('user_id', $me)->get() as $row) {
                $subscription = $hasSubscription ? $row->subscription : null;
                if (($hasHidden && $row->is_hidden) || in_array($subscription, ['ignore', 'hide'], true)) {
                    $hiddenTags[] = (int) $row->tag_id;
                } elseif (in_array($subscription, ['follow', 'lurk'], true)) {
                    $followedTags[] = (int) $row->tag_id;
                }
            }
        }

        $state = $this->db->table('discussion_user')
            ->where('user_id', $me)
            ->whereIn('discussion_id', $ids)
            ->get(['discussion_id', 'last_read_post_number', 'subscription'])
            ->keyBy('discussion_id')
            ->all();

        return [
            'authors' => $authors,
            'followedTags' => $followedTags,
            'hiddenTags' => $hiddenTags,
            'tagShare' => $this->tagShare($me),
            'state' => $state,
        ];
    }

    /**
     * The share of the reader's recent activity in each tag: a discussion read
     * counts 1, one replied in 3, a liked post 2 (last 180 days).
     *
     * @return array<int, float> tag id => 0..1
     */
    private function tagShare(int $me): array
    {
        if (! $this->hasTable('discussion_tag')) return [];

        $since = Carbon::now()->subDays(180);
        $count = [];
        $add = function ($discussionIds, float $weight) use (&$count) {
            $discussionIds = array_values(array_unique(array_map('intval', $discussionIds->all())));
            if (! $discussionIds) return;
            foreach ($this->db->table('discussion_tag')->whereIn('discussion_id', $discussionIds)->pluck('tag_id') as $tag) {
                $count[(int) $tag] = ($count[(int) $tag] ?? 0) + $weight;
            }
        };

        $add($this->db->table('discussion_user')->where('user_id', $me)->where('last_read_post_number', '>', 0)
            ->where(fn ($q) => $q->whereNull('last_read_at')->orWhere('last_read_at', '>=', $since))
            ->orderByDesc('last_read_at')->limit(300)->pluck('discussion_id'), 1.0);

        $add($this->db->table('posts')->where('user_id', $me)->where('type', 'comment')->where('created_at', '>=', $since)
            ->orderByDesc('id')->limit(300)->pluck('discussion_id'), 3.0);

        if ($this->hasTable('post_likes')) {
            $add($this->db->table('post_likes')->join('posts', 'posts.id', '=', 'post_likes.post_id')
                ->where('post_likes.user_id', $me)->orderByDesc('post_likes.post_id')->limit(300)->pluck('posts.discussion_id'), 2.0);
        }

        $total = array_sum($count);

        return $total > 0 ? array_map(fn ($n) => $n / $total, $count) : [];
    }

    private function hasTable(string $table): bool
    {
        return self::$columns[$table]['@table'] ??= $this->db->getSchemaBuilder()->hasTable($table);
    }

    private function hasColumn(string $table, string $column): bool
    {
        return self::$columns[$table][$column] ??= $this->hasTable($table) && $this->db->getSchemaBuilder()->hasColumn($table, $column);
    }
}
