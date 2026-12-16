<?php

declare(strict_types=1);

namespace Inbox\Push;

/**
 * Posts to a topic of an ntfy server.
 */
final readonly class Ntfy
{
    /** A send waits for its push, so not for long. */
    private const int TIMEOUT_MS = 2000;

    public function __construct(private string $server)
    {
    }

    /**
     * @throws \RuntimeException when ntfy did not take it; never names the topic
     */
    public function post(#[\SensitiveParameter] string $topic, string $body): void
    {
        $curl = curl_init(rtrim($this->server, '/') . '/' . $topic);
        if ($curl === false) {
            throw new \RuntimeException('curl did not start');
        }
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: text/plain'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS_STR => 'https',
            CURLOPT_TIMEOUT_MS => self::TIMEOUT_MS,
        ]);
        if (curl_exec($curl) === false) {
            // The number only: curl's own message can hold the address.
            throw new \RuntimeException('curl error ' . curl_errno($curl));
        }
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status !== 200) {
            throw new \RuntimeException('ntfy answered ' . $status);
        }
    }
}
