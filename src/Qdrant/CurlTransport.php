<?php
declare(strict_types=1);
namespace Vector\Qdrant;

/**
 * Real Qdrant Cloud transport: cURL with the api-key header. Matches the callable
 * contract that Client expects: fn(method, path, ?body): {status, body}.
 */
final class CurlTransport
{
    public function __construct(private string $baseUrl, private string $apiKey) {}

    /** @return array{status:int,body:?array} */
    public function __invoke(string $method, string $path, ?array $body): array
    {
        $ch = curl_init($this->baseUrl . $path);
        $headers = ['Content-Type: application/json'];
        if ($this->apiKey !== '') {
            $headers[] = 'api-key: ' . $this->apiKey;
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 30,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES));
        }
        $raw    = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err    = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new \RuntimeException("Qdrant transport error: {$err}");
        }
        $decoded = json_decode((string) $raw, true);
        return ['status' => $status, 'body' => is_array($decoded) ? $decoded : null];
    }
}
