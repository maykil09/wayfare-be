<?php

/*
 * How suggested places are ranked. Each component scores from 0 to 1 and is multiplied by
 * its weight; weights are relative, so they do not need to add up to 1.
 *
 * No votes scores 0.5 and unanimous support scores 1, so while votes weigh more than twice
 * the rest combined, a unanimous choice always beats a place nobody voted for.
 */
return [
    'weights' => [
        'votes' => (float) env('RANKING_WEIGHT_VOTES', 0.7),
        'proximity' => (float) env('RANKING_WEIGHT_PROXIMITY', 0.2),
        'relevance' => (float) env('RANKING_WEIGHT_RELEVANCE', 0.1),
    ],

    // Distance at which the proximity score has dropped to one half.
    'proximity_half_distance_meters' => 10000,
];
