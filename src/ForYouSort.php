<?php

/*
 * This file is part of nwnuyhs/flarum-for-you.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

namespace Nwnuyhs\ForYou;

use Flarum\Api\Context as FlarumContext;
use Tobyz\JsonApiServer\Context;
use Tobyz\JsonApiServer\Schema\Sort;

/**
 * The `forYou` sort name, so GET /api/discussions?sort=forYou is accepted.
 *
 * Discussion lists go through Flarum's search, which only orders by columns:
 * the ordering itself is done by ApplyForYou, a search mutator. Registering
 * the name also keeps the index endpoint's before hook (ApplyForYou::remember)
 * informed of who is asking.
 */
class ForYouSort extends Sort
{
    public static function make(string $name): static
    {
        return new static($name);
    }

    public function apply(object $query, string $direction, Context $context): void
    {
        // lists that don't use the search (none today): no particular order
    }
}
