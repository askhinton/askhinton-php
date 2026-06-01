<?php
declare(strict_types=1);

namespace AskHinton;

// Official AskHinton CRM PHP SDK.
//
//   composer require askhinton/sdk
//
//   $ah = new \AskHinton\Client(['apiKey' => getenv('ASKHINTON_KEY')]);
//   foreach ($ah->companies()->iter() as $c) { echo $c['name'], "\n"; }
//
// Curl-based, no external HTTP deps. Cursor pagination is handled by iter() on every list resource.

final class AskHintonError extends \Exception {
    public int $status;
    public mixed $body;
    public function __construct(int $status, mixed $body, string $message) {
        parent::__construct($message);
        $this->status = $status;
        $this->body = $body;
    }
}

final class Client {
    private string $apiKey;
    private string $baseUrl;

    public function __construct(array $opts) {
        $this->apiKey = $opts['apiKey'] ?? throw new \InvalidArgumentException('apiKey is required.');
        $this->baseUrl = rtrim($opts['baseUrl'] ?? 'https://app.askhinton.com/api/v1', '/');
    }

    public function companies(): CompaniesResource     { return new CompaniesResource($this); }
    public function leads(): LeadsResource             { return new LeadsResource($this); }
    public function opportunities(): OpportunitiesResource { return new OpportunitiesResource($this); }
    public function activities(): ActivitiesResource   { return new ActivitiesResource($this); }
    public function tasks(): TasksResource             { return new TasksResource($this); }
    public function pipelines(): PipelinesResource     { return new PipelinesResource($this); }

    /** @internal */
    public function request(string $method, string $path, mixed $body = null, array $query = []): mixed {
        $clean = array_filter($query, fn($v) => $v !== null);
        $url = $this->baseUrl . $path . ($clean ? '?' . http_build_query($clean) : '');
        $ch = curl_init($url);
        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Accept: application/json',
            'User-Agent: askhinton-php/0.1.0',
        ];
        $opts = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => $headers,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS]    = json_encode($body);
            $opts[CURLOPT_HTTPHEADER][]  = 'Content-Type: application/json';
        }
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($resp === false) throw new AskHintonError(0, null, "curl error: $err");
        $parsed = $resp === '' ? null : json_decode($resp, true);
        if ($status >= 400) throw new AskHintonError($status, $parsed, "AskHinton API $status $method $path");
        return $parsed;
    }

    /** @internal */
    public function iterate(string $path, array $query = []): \Generator {
        $cursor = null;
        while (true) {
            $q = $query;
            $q['after'] = $cursor;
            $q['limit'] = 200;
            $page = $this->request('GET', $path, null, $q);
            foreach (($page['items'] ?? []) as $item) yield $item;
            $cursor = $page['nextCursor'] ?? null;
            if ($cursor === null) return;
        }
    }
}

abstract class BaseResource {
    public function __construct(protected Client $client) {}
}

final class CompaniesResource extends BaseResource {
    public function list(?string $after = null, ?int $limit = null): array {
        return $this->client->request('GET', '/companies', null, ['after' => $after, 'limit' => $limit]);
    }
    public function get(string $id): array { return $this->client->request('GET', "/companies/$id"); }
    public function create(array $fields): array { return $this->client->request('POST', '/companies', $fields); }
    public function iter(): \Generator { yield from $this->client->iterate('/companies'); }
    public function contacts(string $companyId, ?string $after = null, ?int $limit = null): array {
        return $this->client->request('GET', "/companies/$companyId/contacts", null, ['after' => $after, 'limit' => $limit]);
    }
    public function iterContacts(string $companyId): \Generator {
        yield from $this->client->iterate("/companies/$companyId/contacts");
    }
}

final class LeadsResource extends BaseResource {
    public function list(?string $after = null, ?int $limit = null): array {
        return $this->client->request('GET', '/leads', null, ['after' => $after, 'limit' => $limit]);
    }
    public function get(string $id): array { return $this->client->request('GET', "/leads/$id"); }
    public function create(array $fields): array { return $this->client->request('POST', '/leads', $fields); }
    public function iter(): \Generator { yield from $this->client->iterate('/leads'); }
}

final class OpportunitiesResource extends BaseResource {
    public function list(?string $status = null, ?string $after = null, ?int $limit = null): array {
        return $this->client->request('GET', '/opportunities', null, ['status' => $status, 'after' => $after, 'limit' => $limit]);
    }
    public function get(string $id): array { return $this->client->request('GET', "/opportunities/$id"); }
    public function iter(?string $status = null): \Generator {
        yield from $this->client->iterate('/opportunities', ['status' => $status]);
    }
}

final class ActivitiesResource extends BaseResource {
    public function list(?string $after = null, ?int $limit = null): array {
        return $this->client->request('GET', '/activities', null, ['after' => $after, 'limit' => $limit]);
    }
    public function iter(): \Generator { yield from $this->client->iterate('/activities'); }
}

final class TasksResource extends BaseResource {
    public function list(?bool $activeOnly = null, ?string $after = null, ?int $limit = null): array {
        return $this->client->request('GET', '/tasks', null, [
            'activeOnly' => $activeOnly === null ? null : ($activeOnly ? 'true' : 'false'),
            'after' => $after, 'limit' => $limit,
        ]);
    }
    public function get(string $id): array { return $this->client->request('GET', "/tasks/$id"); }
    public function iter(?bool $activeOnly = null): \Generator {
        yield from $this->client->iterate('/tasks', [
            'activeOnly' => $activeOnly === null ? null : ($activeOnly ? 'true' : 'false'),
        ]);
    }
}

final class PipelinesResource extends BaseResource {
    public function list(?string $after = null, ?int $limit = null): array {
        return $this->client->request('GET', '/pipelines', null, ['after' => $after, 'limit' => $limit]);
    }
    public function get(string $id): array { return $this->client->request('GET', "/pipelines/$id"); }
    public function iter(): \Generator { yield from $this->client->iterate('/pipelines'); }
}
