# For You for Flarum

A **推荐 / For you** list for Flarum 2, after X's open-source "For You" algorithm ([xai-org/x-algorithm](https://github.com/xai-org/x-algorithm)). Every refresh brings a different set, so more of the forum gets seen.

## How discussions are ranked

1. **Candidates**: the 600 most recently active discussions the list may show (with the page's tag and visibility), plus the 100 most replied-to (evergreen).
2. **Filters**: the reader's own discussions, discussions they ignore, tags they hide or ignore.
3. **Value**: a weighted sum of what people did with the discussion, with x-algorithm's weights (`home-mixer/params/param.rs`): reply 5.0, like 0.708, bookmark 2.118, view 0.274, the author replying back 15.0 (up to 3). The sum is log-scaled.
4. **Multipliers**:
   - freshness halves every 36 hours, never below 0.05 (older good discussions still come up);
   - fewer than 30 views and under 4 days old ×1.5 (new posts get their chance);
   - a reply in the last day ×1.25;
   - author followed ×1.6 (ianm/follow-users), tag followed ×1.3 (fof/follow-tags);
   - up to ×1.8 for the tags the reader reads, replies and likes in most (last 180 days);
   - read to the end ×0.3, new replies since reading ×1.1;
   - shown in an earlier batch: within 3 h ×0.05, 24 h ×0.3, 3 days ×0.7.
5. **Randomness**: ×0.8–1.25, so each refresh differs.
6. **Author diversity**: an author's next discussion in the list counts `(1 − 0.25) × 0.5^k + 0.25` (x-algorithm's diversity multiplier).

The first page builds a new batch of 300; scrolling further reads the same batch (cached 30 minutes). Guests are told apart by their browser session.

## Use

- `GET /api/discussions?sort=forYou` (any filter, e.g. `filter[tag]=…`).
- Admin setting **Open "For you" first** (on by default): 推荐 is the first sort and the default list. Off: it's one more sort.
- With [X Theme](https://x.it6.cc) it is the first feed tab; pull to refresh or tap 推荐 again for a new set.

Optional data it uses when present: flarum/likes, fof/bookmarks, ianm/follow-users, fof/follow-tags, X Theme's view counts.

## Install

```sh
composer require nwnuyhs/flarum-for-you
php flarum migrate
php flarum cache:clear
```

MIT licensed.
