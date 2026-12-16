<?php

/**
 * What the Swagger pages in swagger-docs/<name>/ have in common, so each folder only says what is its own:
 *
 *   swaggerServeSpec([...])  — the folder's api-docs.php: builds (or reads from the cache) its OpenAPI document and prints it
 *   swaggerRenderUi([...])   — the folder's swagger-ui.php: the viewer page for that document
 *
 * Both go through the gate in swagger-access.php (development only unless SWAGGER_ENABLED=true).
 */

require_once __DIR__ . '/swagger-access.php';

/**
 * Print the OpenAPI document of one Swagger folder.
 *
 * Options:
 *   dir          the folder's __DIR__ (cache name, "servers" entry)                                 required
 *   title, description, version
 *   routes       list of route file names (no .php) to document, or null for every route file
 *   services     list of service / lib file names (no .php) to load, or null for all of them ([] = none)
 *   login        false: do not add the generated POST /api/login (the folder describes its own login)
 *   configure    callable(Swaggerize $swagz): void — hand-written details (addSchema, patchOperation, ...)
 *   sources      extra files whose change must rebuild the document (the folder's own definition files)
 *
 * Building reads the route files and the services (seconds for the whole app), so the result is cached in the temp folder and rebuilt
 * only when one of the files it is made from changes (size or modified time), or with ?refresh=1.
 */
function swaggerServeSpec(array $o): void
{
    swaggerRequireEnabled();

    @ini_set('display_errors', '0');
    @set_time_limit(120);

    $root = dirname(__DIR__);

    // what the document is made of: the generator, the route files and services it reads, and the folder's own files
    $routes = $o['routes'] ?? null;
    $files  = array_merge(
        [__FILE__, __DIR__ . '/Swaggerize.php', $root . '/app/routes/README.md'],
        (array) ($o['sources'] ?? []),
        $routes === null
            ? (glob($root . '/app/routes/*.php') ?: [])
            : array_map(fn ($r) => $root . '/app/routes/' . $r . '.php', $routes),
        ($o['services'] ?? null) === null
            ? array_merge(glob($root . '/app/services/*.php') ?: [], glob($root . '/app/lib/*.php') ?: [])
            : array_map(fn ($sv) => $root . '/app/services/' . $sv . '.php', $o['services'])
    );
    $stamp = '';
    foreach ($files as $file) {
        $stamp .= $file . '|' . @filemtime($file) . '|' . @filesize($file) . "\n";
    }
    $stamp    .= swaggerBasePath($o['dir']);
    $cacheKey  = md5($stamp);
    $cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fims-api-docs-' . md5($o['dir']) . (isset($_GET['pretty']) ? '-pretty' : '') . '.json';

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    if (!isset($_GET['refresh']) && is_file($cacheFile)) {
        $cached = json_decode((string) file_get_contents($cacheFile), true);
        if (is_array($cached) && ($cached['key'] ?? '') === $cacheKey) {
            echo $cached['json'];
            return;
        }
    }

    require_once __DIR__ . '/Swaggerize.php';

    $swagz = new Swaggerize([''], ['login' => $o['login'] ?? true] + ($routes === null ? [] : ['routes' => $routes, 'services' => $o['services'] ?? null]));
    $swagz->setTitle($o['title'])
          ->setDescription($o['description'])
          ->setVersion($o['version'] ?? '1.0.0')
          ->pruneUnusedSchemas();

    $swagz->addServer(swaggerBasePath($o['dir']), 'This server');

    if (isset($o['configure']) && is_callable($o['configure'])) {
        ($o['configure'])($swagz);
    }

    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
    if (isset($_GET['pretty'])) {
        $flags |= JSON_PRETTY_PRINT;
    }
    $json = json_encode($swagz->generate(), $flags);

    if ($json !== false) {
        $tmp = $cacheFile . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, json_encode(['key' => $cacheKey, 'json' => $json])) !== false) {
            @rename($tmp, $cacheFile);
            @unlink($tmp);
        }
    }

    echo $json;
}

/**
 * Print the Swagger UI page of one Swagger folder.
 *
 * Options:  dir (the folder's __DIR__), title, spec (URL of the document, default ./api-docs.php), note (one line under the page, optional),
 *           persistAuthorization (default true: the token of Authorize is kept in the browser and restored on the next visit)
 *
 * The browser keeps that token under ONE key ("authorized") per site, shared by every Swagger page on it. Two documents whose tokens are
 * not interchangeable must not share it — the FIMS document's /api token is refused by /LIBIS/api/v1/* and the other way round — so the LIBIS
 * page passes persistAuthorization => false: it neither reads nor overwrites the FIMS page's token (and you log in again after a reload).
 *
 * The viewer files are the local copy in swagger/ (the one the framework ships) — nothing comes from a CDN. Every URL is relative on purpose:
 * the live site runs from a sub-folder (/fims-nha/) and the sub-folder shim rewrites any quoted string that starts with a slash
 * (see _shared/subfolder-prefix.php).
 */
function swaggerRenderUi(array $o): void
{
    swaggerRequireEnabled();

    // swagger-docs/<name>/ -> ../../swagger/
    $root   = str_replace('\\', '/', dirname(__DIR__));
    $rel    = trim(substr(str_replace('\\', '/', $o['dir']), strlen($root)), '/');
    $assets = str_repeat('../', $rel === '' ? 0 : substr_count($rel, '/') + 1) . 'swagger/';

    $title = htmlspecialchars($o['title'], ENT_QUOTES, 'UTF-8');
    $spec  = json_encode($o['spec'] ?? './api-docs.php', JSON_UNESCAPED_SLASHES);
    $css   = htmlspecialchars($assets . 'swagger-ui.css', ENT_QUOTES, 'UTF-8');
    $js    = htmlspecialchars($assets . 'swagger-ui-bundle.js', ENT_QUOTES, 'UTF-8');

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');

    $page = <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>__TITLE__</title>
    <link rel="stylesheet" type="text/css" href="__CSS__">
    <style>
        html { box-sizing: border-box; overflow-y: scroll; }
        *, *:before, *:after { box-sizing: inherit; }
        body { margin: 0; background: #fafafa; }
        .swagger-ui .topbar { display: none; }
        .swagger-ui .opblock-tag { font-size: 18px; padding: 6px 10px; }
        #docs-error { display: none; max-width: 760px; margin: 60px auto; padding: 20px 24px; background: #fff; border: 1px solid #f1b0b7;
                      border-left: 5px solid #dc3545; border-radius: 4px; font-family: sans-serif; color: #333; }
        #docs-error code { background: #f4f4f4; padding: 1px 5px; }
    </style>
</head>
<body>
    <div id="docs-error"></div>
    <div id="swagger-ui"></div>

    <script src="__JS__" charset="UTF-8"></script>
    <script>
        window.onload = function () {
            // Reachability check first: a PHP fatal in the generator would otherwise show as an empty page.
            fetch(__SPEC__, {credentials: 'same-origin'}).then(function (res) {
                return res.text().then(function (text) {
                    var spec = null;
                    try { spec = JSON.parse(text); } catch (e) {}
                    if (!res.ok || !spec) {
                        var box = document.getElementById('docs-error');
                        box.style.display = 'block';
                        box.textContent = '';
                        var h = document.createElement('strong');
                        h.textContent = res.status === 404
                            ? 'The API documentation is switched off on this server.'
                            : 'The API document could not be generated (HTTP ' + res.status + ').';
                        box.appendChild(h);
                        var p = document.createElement('p');
                        p.innerHTML = res.status === 404
                            ? 'It is served in development only. To publish it here on purpose, set <code>SWAGGER_ENABLED=true</code> in <code>.env</code>.'
                            : 'Open <code>api-docs.php</code> of this folder directly to see the error.';
                        box.appendChild(p);
                        return;
                    }

                    window.ui = SwaggerUIBundle({
                        spec: spec,                       // already fetched — no second generation
                        dom_id: '#swagger-ui',
                        deepLinking: true,
                        filter: true,                     // 'Filter by tag' box: type part of a tag name to narrow the groups
                        docExpansion: 'none',             // tags collapsed
                        defaultModelsExpandDepth: -1,     // no schemas list at the bottom
                        displayRequestDuration: true,
                        tryItOutEnabled: true,
                        persistAuthorization: __PERSIST__,
                        presets: [SwaggerUIBundle.presets.apis],
                        layout: 'BaseLayout',
                        // Every Try-it-out call is a LIVE call: never answer it from the browser's HTTP cache. A permanent redirect (301) that an
                        // earlier, misconfigured server answered stays stored by the browser and is followed without asking the server again, so the
                        // call keeps failing with "Failed to fetch" (and leaves no line in the server log) even after the server is fixed.
                        requestInterceptor: function (request) {
                            request.cache = 'no-store';
                            return request;
                        },
                        // After POST /api/login (or /LIBIS/api/v1/login) succeeds, put the token into "Authorize" so the locked routes can be tried right away.
                        responseInterceptor: function (response) {
                            try {
                                if (response.ok && /\/api\/(?:v1\/)?login$/.test(response.url.split('?')[0])) {
                                    var body = typeof response.body === 'string' ? JSON.parse(response.body) : response.body;
                                    if (body && body.JWT) {
                                        window.ui.preauthorizeApiKey('Bearer', 'Bearer ' + body.JWT);
                                    }
                                }
                            } catch (e) { /* the response is shown as it is */ }
                            return response;
                        }
                    });
                });
            }).catch(function (err) {
                var box = document.getElementById('docs-error');
                box.style.display = 'block';
                box.textContent = 'Could not load the API document: ' + err;
            });
        };
    </script>
</body>
</html>
HTML;

    $persist = ($o['persistAuthorization'] ?? true) ? 'true' : 'false';

    echo str_replace(['__TITLE__', '__CSS__', '__JS__', '__SPEC__', '__PERSIST__'], [$title, $css, $js, $spec, $persist], $page);
}
