<?php

/*
 * This file is part of nwnuyhs/flarum-for-you.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

// Which discussions each reader was shown in the 推荐 list, and when (src/Impressions).
return [
    'up' => function (Builder $schema) {
        if ($schema->hasTable('for_you_impressions')) {
            return;
        }

        $schema->create('for_you_impressions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('viewer', 42);
            $table->unsignedInteger('discussion_id');
            $table->dateTime('served_at');

            $table->index(['viewer', 'discussion_id']);
            $table->index('served_at');
            $table->foreign('discussion_id')->references('id')->on('discussions')->cascadeOnDelete();
        });
    },

    'down' => function (Builder $schema) {
        $schema->dropIfExists('for_you_impressions');
    },
];
