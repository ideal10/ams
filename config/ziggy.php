<?php

return [
    'filter' => function ($route) {
        $domain = $route->domain();

        if (!$domain) {
            return true;
        }

        return request()->getHost() === $domain;
    },
];
