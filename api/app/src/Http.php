<?php
declare(strict_types=1);

/** An error that is shown to the visitor: status code + German message. */
final class HttpError extends Exception
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message);
    }
}

final class Request
{
    /**
     * @param array<string,string> $query
     * @param array<string,mixed> $body
     * @param array<string,string> $headers lower-case names
     * @param array<string,string> $cookies
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $body = [],
        public readonly array $headers = [],
        public readonly string $ip = '0.0.0.0',
        public readonly array $cookies = [],
        /** Raw body for the few routes that accept a file (CSV upload); empty otherwise. */
        public readonly string $raw = '',
    ) {}

    /** Routes that take a CSV file as the body (everything else: JSON, max 64 KB). */
    public const UPLOAD_ROUTES = ['/admin/import/zoho/upload', '/admin/import/bexio/upload'];
    /** Body types accepted there: CSV, and the bexio export as Excel. */
    public const UPLOAD_TYPES = ['text/csv', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/octet-stream'];
    public const UPLOAD_MAX = 10 * 1024 * 1024;

    public static function fromGlobals(string $prefix = '/api'): self
    {
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        if (str_starts_with($path, $prefix)) {
            $path = substr($path, strlen($prefix));
        }
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = (string) $v;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        $body = [];
        $route = '/' . trim($path, '/');
        $type = strtolower(trim(explode(';', $headers['content-type'] ?? '')[0]));
        if (in_array($route, self::UPLOAD_ROUTES, true) && in_array($type, self::UPLOAD_TYPES, true)) {
            $file = file_get_contents('php://input', false, null, 0, self::UPLOAD_MAX + 1) ?: '';
            if (strlen($file) > self::UPLOAD_MAX) {
                throw new HttpError(413, 'Die Datei ist zu gross (max. 10 MB).');
            }
            return new self(strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'), $route, array_map('strval', $_GET), [], $headers,
                (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), array_map('strval', $_COOKIE), $file);
        }
        $raw = file_get_contents('php://input', false, null, 0, 65536) ?: '';
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                throw new HttpError(400, 'Die Anfrage konnte nicht gelesen werden.');
            }
            $body = $decoded;
        }
        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            '/' . trim($path, '/'),
            array_map('strval', $_GET),
            $body,
            $headers,
            (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
            array_map('strval', $_COOKIE),
        );
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }
}

final class Response
{
    /** @param array<string,string> $headers */
    public function __construct(
        public readonly int $status,
        public readonly array $body = [],
        public array $headers = [],
        /** Non-JSON body (calendar file); its type comes from $headers['Content-Type']. */
        public readonly ?string $raw = null,
    ) {}

    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: ' . ($this->raw !== null ? ($this->headers['Content-Type'] ?? 'text/plain; charset=utf-8') : 'application/json; charset=utf-8'));
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        foreach ($this->headers as $k => $v) {
            if ($k !== 'Content-Type') {
                header("$k: $v", false);
            }
        }
        echo $this->raw ?? json_encode($this->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
