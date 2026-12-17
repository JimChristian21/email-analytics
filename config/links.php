<?php

/*
| Link domains: emails sent from an address at one of these sender domains
| use the matching base URL instead of APP_URL for everything recipients see
| (images, tracking, documents, unsubscribe). Each base URL's host must point
| at this app (DNS + web server + TLS).
|
| LINK_DOMAINS="xtrastock.ca=https://go.xtrastock.ca,other.com=https://links.other.com"
*/

$domains = [];

foreach (array_filter(explode(',', (string) env('LINK_DOMAINS', ''))) as $pair) {
    [$domain, $base] = array_pad(explode('=', $pair, 2), 2, '');

    if (trim($domain) !== '' && trim($base) !== '') {
        $domains[strtolower(trim($domain))] = rtrim(trim($base), '/');
    }
}

return [
    'domains' => $domains,
];
