<?php

declare(strict_types=1);

file_put_contents((string) getenv('OWN_COUNT_FILE'), "hit\n", FILE_APPEND | LOCK_EX);
http_response_code(404);
