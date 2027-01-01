<?php

// Keys belong on a server and never in a browser, so no other website may call us from a page.
return ['paths' => [], 'allowed_methods' => [], 'allowed_origins' => [], 'allowed_origins_patterns' => [], 'allowed_headers' => [], 'exposed_headers' => [], 'max_age' => 0, 'supports_credentials' => false];
