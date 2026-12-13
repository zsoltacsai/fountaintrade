<?php

declare(strict_types=1);

add_filter('http_request_host_is_external', '__return_true');
add_filter('https_ssl_verify', '__return_false');
add_filter('pre_wp_mail', '__return_true');
