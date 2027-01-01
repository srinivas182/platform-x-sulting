<?php

/*
| The single source for the company identity. HQ can override name, slogan and
| contact details in Settings; files live in public/brand. Nothing else in the
| code may hard-code the company name, so a change of name is made once.
*/
return [
    'name' => env('BRAND_NAME', 'Xsulting'),
    'slogan' => 'yOUR Problems, yOUR Solutions',
    'email' => env('BRAND_EMAIL', 'hello@xsulting.com'),
    'logo_on_dark' => '/brand/logo-on-dark.webp',
    'logo_on_light' => '/brand/logo-on-light.webp',
];
