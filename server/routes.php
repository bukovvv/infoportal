<?php

declare(strict_types=1);

use KwInfo\Api\AdminApi;
use KwInfo\Api\PublicApi;
use KwInfo\Api\PushApi;
use KwInfo\Config;
use KwInfo\Http\Router;

$api = new PublicApi();
$admin = new AdminApi();
$push = new PushApi();
$router = new Router();

$router->get('/stations', [$api, 'stations']);
$router->get('/stations/{id}', [$api, 'station']);
$router->get('/stations/{id}/board', [$api, 'board']);
$router->get('/connections', [$api, 'connections']);
$router->get('/trains', [$api, 'searchTrains']);
$router->get('/trains/{number}', [$api, 'trainByNumber']);
$router->get('/trips/{key}', [$api, 'trip']);
$router->get('/punctuality', [$api, 'punctuality']);
$router->get('/network', [$api, 'network']);
$router->get('/live', [$api, 'live']);
$router->get('/status', [$api, 'status']);
$router->get('/notices', [$api, 'notices']);
$router->get('/sitemap.xml', [$api, 'sitemap']);
$router->get('/vehicles/img/{file}', [$api, 'vehicleImage']);
$router->get('/push/key', [$push, 'key']);
$router->post('/push/watch', [$push, 'watch']);
$router->post('/push/unwatch', [$push, 'unwatch']);
$router->post('/push/route-watch', [$push, 'watchRoute']);
$router->post('/push/route-unwatch', [$push, 'unwatchRoute']);

// porównanie dwóch dni rozkładu — tylko w podglądzie dla administratora (/nowyrj27)
if (Config::get('admin_only')) {
    $compare = new KwInfo\Api\CompareApi();
    $router->get('/compare', [$compare, 'summary']);
    $router->get('/compare/route', [$compare, 'route']);
}

// panel administratora (komunikaty) tylko w regionach z komunikatami — dziś Wielkopolska
if (!Config::get('admin_enabled')) {
    return $router;
}
$router->get('/admin/session', [$admin, 'session']);
$router->post('/admin/login', [$admin, 'login']);
$router->post('/admin/logout', [$admin, 'logout']);
$router->post('/admin/logout-all', [$admin, 'logoutAll']);
$router->get('/admin/security', [$admin, 'security']);
$router->post('/admin/2fa/setup', [$admin, 'twoFactorSetup']);
$router->post('/admin/2fa/enable', [$admin, 'twoFactorEnable']);
$router->post('/admin/2fa/disable', [$admin, 'twoFactorDisable']);
$router->get('/admin/notices', [$admin, 'notices']);
$router->post('/admin/notices', [$admin, 'createNotice']);
$router->put('/admin/notices/{id}', [$admin, 'updateNotice']);
$router->delete('/admin/notices/{id}', [$admin, 'deleteNotice']);
$router->get('/admin/log', [$admin, 'log']);
$router->get('/admin/health', [$admin, 'health']);
$router->get('/admin/kw-trains', [$admin, 'kwTrains']);
$router->post('/admin/import', [$admin, 'import']);
$router->get('/admin/v20/{file}', [$admin, 'v20']);

return $router;
