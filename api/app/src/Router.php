<?php
declare(strict_types=1);

/** Minimal router: "GET /admin/bookings/{id}" → handler(Request, array $params). */
final class Router
{
    /** @var list<array{string,string,callable}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        $regex = '#^' . preg_replace('#\\\{([a-z]+)\\\}#', '(?P<$1>[A-Za-z0-9_-]+)', preg_quote($pattern, '#')) . '$#';
        $this->routes[] = [$method, $regex, $handler];
    }

    public function dispatch(Request $req): Response
    {
        $pathMatched = false;
        foreach ($this->routes as [$method, $regex, $handler]) {
            if (!preg_match($regex, $req->path, $m)) {
                continue;
            }
            $pathMatched = true;
            if ($method !== $req->method) {
                continue;
            }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            $out = $handler($req, $params);
            return $out instanceof Response ? $out : new Response(200, $out);
        }
        throw new HttpError($pathMatched ? 405 : 404, 'Unbekannte Anfrage.');
    }
}
