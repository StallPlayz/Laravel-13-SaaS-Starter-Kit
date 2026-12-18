<?php

namespace App\Services;

use App\Events\GmailMessageReceived;
use App\Models\GmailConnection;
use Carbon\Carbon;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GmailApiService
{
    private const API_URL = 'https://gmail.googleapis.com/gmail/v1/users/me/';

    /**
     * @return array{emailAddress: string}
     */
    public function profileWithAccessToken(string $accessToken): array
    {
        $profile = $this->requestWithAccessToken($accessToken, 'GET', 'profile');

        if (! is_string($profile['emailAddress'] ?? null)) {
            throw new RuntimeException('Gmail did not return the connected account address.');
        }

        return ['emailAddress' => $profile['emailAddress']];
    }

    /**
     * @return array{historyId: string, expiration: string}
     */
    public function watchWithAccessToken(string $accessToken): array
    {
        $topic = config('services.gmail.pubsub_topic');

        if (! is_string($topic) || $topic === '') {
            throw new RuntimeException('The Gmail Pub/Sub topic is not configured.');
        }

        $watch = $this->requestWithAccessToken($accessToken, 'POST', 'watch', [], [
            'topicName' => $topic,
            'labelIds' => ['INBOX'],
            'labelFilterBehavior' => 'INCLUDE',
        ]);

        if (! is_string($watch['historyId'] ?? null) || ! is_string($watch['expiration'] ?? null)) {
            throw new RuntimeException('Gmail did not return a valid mailbox watch.');
        }

        return [
            'historyId' => $watch['historyId'],
            'expiration' => $watch['expiration'],
        ];
    }

    public function stopWatch(GmailConnection $connection): void
    {
        $this->request($connection, 'POST', 'stop');
    }

    public function accessTokenFor(GmailConnection $connection): string
    {
        return $this->accessToken($connection);
    }

    /**
     * @return array{
     *     historyId: string|null,
     *     messageIds: list<string>,
     *     deletedIds: list<string>
     * }
     */
    public function historyChanges(GmailConnection $connection, string $startHistoryId): array
    {
        $messageIds = [];
        $deletedIds = [];
        $pageToken = null;
        $historyId = null;

        do {
            $query = [
                'startHistoryId' => $startHistoryId,
                'maxResults' => 500,
            ];

            if ($pageToken !== null) {
                $query['pageToken'] = $pageToken;
            }

            $result = $this->request($connection, 'GET', 'history', $query);

            foreach ($result['history'] ?? [] as $history) {
                foreach ($history['messagesAdded'] ?? [] as $change) {
                    $id = $change['message']['id'] ?? null;

                    if (is_string($id)) {
                        $messageIds[] = $id;
                    }
                }

                foreach ($history['messagesDeleted'] ?? [] as $change) {
                    $id = $change['message']['id'] ?? null;

                    if (is_string($id)) {
                        $deletedIds[] = $id;
                    }
                }
            }

            $historyId = is_string($result['historyId'] ?? null)
                ? $result['historyId']
                : $historyId;
            $pageToken = is_string($result['nextPageToken'] ?? null)
                ? $result['nextPageToken']
                : null;
        } while ($pageToken !== null);

        return [
            'historyId' => $historyId,
            'messageIds' => array_values(array_unique($messageIds)),
            'deletedIds' => array_values(array_unique($deletedIds)),
        ];
    }

    /**
     * @return list<string>
     */
    public function recentCollaborationMessageIds(GmailConnection $connection): array
    {
        $days = max(1, (int) config('services.gmail.initial_sync_days', 30));
        $query = 'newer_than:'.$days.'d {invitation invited collaborator collaboration workspace task assigned shared}';
        $result = $this->request($connection, 'GET', 'messages', [
            'q' => $query,
            'maxResults' => 100,
        ]);

        return collect($result['messages'] ?? [])
            ->pluck('id')
            ->filter(fn (mixed $id): bool => is_string($id))
            ->unique()
            ->values()
            ->all();
    }

    public function syncMessage(GmailConnection $connection, string $messageId): bool
    {
        try {
            $message = $this->request(
                $connection,
                'GET',
                'messages/'.rawurlencode($messageId),
                ['format' => 'full'],
            );
        } catch (RequestException $exception) {
            if ($exception->response?->status() === 404) {
                $connection->messages()->where('gmail_message_id', $messageId)->delete();

                return false;
            }

            throw $exception;
        }

        $payload = is_array($message['payload'] ?? null) ? $message['payload'] : [];
        $headers = $this->headers($payload);
        $subject = $headers['subject'] ?? '(no subject)';
        [$fromName, $fromAddress] = $this->parseSender($headers['from'] ?? '');
        $htmlBody = $this->findBody($payload, 'text/html');
        $plainBody = $this->findBody($payload, 'text/plain');
        $snippet = is_string($message['snippet'] ?? null) ? $message['snippet'] : '';
        $bodyText = $htmlBody !== null
            ? html_entity_decode(strip_tags($htmlBody), ENT_QUOTES | ENT_HTML5, 'UTF-8')
            : ($plainBody ?? $snippet);
        $searchableText = $subject.' '.$headers['from'].' '.$snippet.' '.$bodyText;

        if (! $this->isCollaborationRelated($searchableText)) {
            $connection->messages()->where('gmail_message_id', $messageId)->delete();

            return false;
        }

        if ($htmlBody === null) {
            $htmlBody = '<pre>'.nl2br(e($plainBody ?? $snippet)).'</pre>';
        }

        $internalDate = (int) ($message['internalDate'] ?? now()->getTimestampMs());
        $gmailMessage = $connection->messages()->updateOrCreate(
            ['gmail_message_id' => $messageId],
            [
                'thread_id' => is_string($message['threadId'] ?? null) ? $message['threadId'] : null,
                'from_name' => $fromName,
                'from_address' => $fromAddress,
                'subject' => $subject,
                'html_body' => $htmlBody,
                'received_at' => Carbon::createFromTimestampMs($internalDate),
            ],
        );

        if ($gmailMessage->wasRecentlyCreated) {
            GmailMessageReceived::dispatch($connection->user_id, $gmailMessage->id);
        }

        return true;
    }

    private function request(
        GmailConnection $connection,
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
    ): array {
        $accessToken = $this->accessToken($connection);
        $response = $this->send($accessToken, $method, $path, $query, $body);

        if ($response->status() === 401) {
            $accessToken = $this->refreshAccessToken($connection);
            $response = $this->send($accessToken, $method, $path, $query, $body);
        }

        return $this->responseData($response);
    }

    private function requestWithAccessToken(
        string $accessToken,
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
    ): array {
        return $this->responseData($this->send($accessToken, $method, $path, $query, $body));
    }

    private function send(
        string $accessToken,
        string $method,
        string $path,
        array $query,
        ?array $body,
    ): Response {
        $request = Http::acceptJson()
            ->connectTimeout(5)
            ->timeout(20)
            ->withToken($accessToken);
        $url = self::API_URL.$path;

        return match ($method) {
            'GET' => $request->get($url, $query),
            'POST' => $request->post($url, $body ?? []),
            default => throw new RuntimeException('Unsupported Gmail API request method.'),
        };
    }

    private function responseData(Response $response): array
    {
        $data = $response->throw()->json();

        if (! is_array($data)) {
            throw new RuntimeException('Gmail returned an invalid API response.');
        }

        return $data;
    }

    private function accessToken(GmailConnection $connection): string
    {
        if (is_string($connection->access_token)
            && $connection->access_token_expires_at?->isAfter(now()->addMinute())) {
            return $connection->access_token;
        }

        return $this->refreshAccessToken($connection);
    }

    private function refreshAccessToken(GmailConnection $connection): string
    {
        $response = Http::asForm()
            ->connectTimeout(5)
            ->timeout(15)
            ->post('https://oauth2.googleapis.com/token', [
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'refresh_token' => $connection->refresh_token,
                'grant_type' => 'refresh_token',
            ])
            ->throw()
            ->json();

        if (! is_array($response) || ! is_string($response['access_token'] ?? null)) {
            throw new RuntimeException('Google did not refresh the Gmail access token.');
        }

        $connection->update([
            'access_token' => $response['access_token'],
            'access_token_expires_at' => now()->addSeconds(max(60, (int) ($response['expires_in'] ?? 3600))),
        ]);

        return $response['access_token'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private function headers(array $payload): array
    {
        $headers = [];

        foreach ($payload['headers'] ?? [] as $header) {
            if (! is_string($header['name'] ?? null) || ! is_string($header['value'] ?? null)) {
                continue;
            }

            $headers[mb_strtolower($header['name'])] = mb_decode_mimeheader($header['value']);
        }

        return $headers;
    }

    /**
     * @return array{string|null, string|null}
     */
    private function parseSender(string $sender): array
    {
        if (preg_match('/^(.*?)\s*<([^>]+)>$/', trim($sender), $matches) === 1) {
            return [trim($matches[1], " \t\n\r\0\x0B\""), trim($matches[2])];
        }

        return [null, $sender !== '' ? trim($sender) : null];
    }

    /**
     * @param  array<string, mixed>  $part
     */
    private function findBody(array $part, string $mimeType): ?string
    {
        if (($part['mimeType'] ?? null) === $mimeType && is_string($part['body']['data'] ?? null)) {
            $encoded = strtr($part['body']['data'], '-_', '+/');
            $decoded = base64_decode($encoded, true);

            return is_string($decoded) ? $decoded : null;
        }

        foreach ($part['parts'] ?? [] as $child) {
            if (is_array($child) && ($body = $this->findBody($child, $mimeType)) !== null) {
                return $body;
            }
        }

        return null;
    }

    private function isCollaborationRelated(string $text): bool
    {
        return preg_match(
            '/\b(invitation|invited|collaboration|collaborator|workspace|task|assigned|shared)\b/i',
            $text,
        ) === 1;
    }
}
