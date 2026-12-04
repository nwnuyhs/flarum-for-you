<?php

/*
 * This file is part of nwnuyhs/flarum-for-you.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

namespace Nwnuyhs\ForYou;

use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\DiscussionResource;
use Flarum\Discussion\Search\DiscussionSearcher;
use Flarum\Extend;
use Flarum\Search\Database\DatabaseSearchDriver;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js'),

    new Extend\Locales(__DIR__.'/locale'),

    // GET /api/discussions?sort=forYou: the 推荐 list (src/ApplyForYou, src/Ranker)
    (new Extend\ApiResource(DiscussionResource::class))
        ->sorts(fn () => [ForYouSort::make(ApplyForYou::SORT)])
        ->endpoint('index', fn (Endpoint\Index $endpoint) => $endpoint->before(fn (Context $context) => ApplyForYou::remember($context))),

    (new Extend\SearchDriver(DatabaseSearchDriver::class))
        ->addMutator(DiscussionSearcher::class, ApplyForYou::class),

    // 推荐 first, and the list a visitor sees first
    (new Extend\Settings())
        ->default('nwnuyhs-for-you.default', true)
        ->serializeToForum('forYouDefault', 'nwnuyhs-for-you.default', 'boolval'),
];
