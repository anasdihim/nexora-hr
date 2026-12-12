<?php
declare(strict_types=1);

namespace Portal;

use RuntimeException;

final class OdooError extends RuntimeException
{
    public function __construct(public readonly string $kind, string $message, public readonly int $retryAfter = 0)
    {
        parent::__construct($message);
    }
}

final class Odoo
{
    private int $company = 0;
    private array $locale = [];
    private ?\CurlHandle $connection = null;
    private ?\CurlMultiHandle $multi = null;

    public function __construct(
        private readonly string $url,
        private readonly string $database,
        private readonly int $uid = 0,
        private readonly string $credential = '',
    ) {}

    public static function fromEnvironment(int $uid = 0, string $credential = ''): self
    {
        $url = rtrim((string) (getenv('ODOO_URL') ?: 'http://127.0.0.1:8069'), '/');
        $parts = parse_url($url) ?: [];
        if (!isset($parts['host']) || isset($parts['user'], $parts['pass']) || isset($parts['user'])
            || isset($parts['query']) || isset($parts['fragment']) ||
            (($parts['scheme'] ?? '') !== 'https' &&
            (($parts['scheme'] ?? '') !== 'http' || !in_array($parts['host'], ['127.0.0.1', 'localhost', '[::1]'], true)))) {
            throw new OdooError('config', 'Configurez une URL Odoo HTTPS ou une adresse locale HTTP.');
        }
        return new self($url, trim((string) getenv('ODOO_DB')), $uid, $credential);
    }

    public function version(): string
    {
        $reply = $this->request('common', 'version', []);
        $series = $reply['server_serie'] ?? '';
        if (!is_string($series) || !preg_match('/^(?:saas~)?(?:19|20)(?:\.|$)/', $series)) {
            throw new OdooError('version', 'Ce portail nécessite Odoo 19 ou 20.');
        }
        return (string) ($reply['server_version'] ?? $series);
    }

    public function configured(): bool
    {
        return $this->database !== '';
    }

    public function authenticate(string $login, string $credential): int
    {
        if (!$this->configured()) {
            throw new OdooError('config', 'Renseignez ODOO_DB dans la configuration du portail.');
        }
        $this->version();
        $id = $this->request('common', 'authenticate', [$this->database, $login, $credential, new \stdClass()]);
        if (!is_int($id) || $id < 1) {
            throw new OdooError('auth', 'Identifiant, mot de passe ou clé API Odoo incorrect.');
        }
        return $id;
    }

    public function setCompany(int $id): void
    {
        $this->company = $id;
    }

    public function setLocale(string $language, string $timezone): void
    {
        $this->locale = array_filter(['lang' => $language, 'tz' => $timezone]);
    }

    public function call(string $model, string $method, array $arguments = [], array $options = []): mixed
    {
        $args = $this->objectArguments($model, $method, $arguments, $options);
        try {
            return $this->request('object', 'execute_kw', $args);
        } catch (OdooError $error) {
            if (!self::isRead($model, $method) || $error->kind !== 'rate_limit' || $error->retryAfter > 2) {
                throw $error;
            }
            sleep(max(1, $error->retryAfter));
            return $this->request('object', 'execute_kw', $args);
        }
    }

    private static function isRead(string $model, string $method): bool
    {
        return in_array($method, ['read', 'search_read', 'search_count', 'has_group', 'fields_get'], true)
            || ($method === 'get_allocation_data_request' && in_array($model, ['hr.leave.type', 'hr.work.entry.type'], true));
    }

    /** Run independent reads together; never use this for RPC writes. */
    public function readTogether(array $calls, array $optional = []): array
    {
        $multi = $this->multi ??= curl_multi_init();
        $pending = $results = $delayed = [];
        $retryAfter = 0;
        try {
            foreach ($calls as $key => [$model, $method, $arguments, $options]) {
                if (!self::isRead($model, $method)) {
                    throw new \LogicException('Only Odoo reads may be batched.');
                }
                $curl = curl_init($this->url . '/jsonrpc');
                $id = $this->configureRequest($curl, 'object', 'execute_kw',
                    $this->objectArguments($model, $method, $arguments, $options));
                if (curl_multi_add_handle($multi, $curl) !== CURLM_OK) {
                    throw new OdooError('network', 'Service Odoo temporairement indisponible.');
                }
                $pending[$key] = [$curl, $id];
            }

            $this->runMulti($multi);
            foreach ($pending as $key => [$curl, $id]) {
                try {
                    $results[$key] = $this->decodeTransfer($id, $curl);
                } catch (OdooError $error) {
                    if ($error->kind === 'rate_limit' && $error->retryAfter <= 2) {
                        $delayed[] = $key;
                        $retryAfter = max(1, $retryAfter, $error->retryAfter);
                    } elseif (!in_array($key, $optional, true) || !in_array($error->kind, ['access', 'rpc'], true)) {
                        throw $error;
                    }
                    $results[$key] = null;
                }
            }
        } finally {
            foreach ($pending as [$curl]) {
                curl_multi_remove_handle($multi, $curl);
            }
        }
        if ($delayed) {
            sleep($retryAfter);
            foreach ($delayed as $key) {
                [$model, $method, $arguments, $options] = $calls[$key];
                try {
                    $results[$key] = $this->request('object', 'execute_kw', $this->objectArguments($model, $method, $arguments, $options));
                } catch (OdooError $error) {
                    if (!in_array($key, $optional, true) || !in_array($error->kind, ['access', 'rpc'], true)) {
                        throw $error;
                    }
                }
            }
        }
        return $results;
    }

    private function runMulti(\CurlMultiHandle $multi): void
    {
        do {
            $status = curl_multi_exec($multi, $running);
            if ($status !== CURLM_OK) {
                throw new OdooError('network', 'Service Odoo temporairement indisponible.');
            }
            if ($running && curl_multi_select($multi, 1.0) === -1) {
                usleep(10000);
            }
        } while ($running);
    }

    private function objectArguments(string $model, string $method, array $arguments, array $options): array
    {
        $context = $this->locale;
        if ($this->company) {
            $context['allowed_company_ids'] = [$this->company];
        }
        $options['context'] = (object) (($options['context'] ?? []) + $context);
        return [
            $this->database, $this->uid, $this->credential, $model, $method, $arguments, (object) $options,
        ];
    }

    public function search(string $model, array $domain, array $fields, string $order = 'id desc', int $limit = 80, int $offset = 0): array
    {
        return $this->call($model, 'search_read', [$domain], compact('fields', 'order', 'limit', 'offset'));
    }

    public function count(string $model, array $domain): int
    {
        return (int) $this->call($model, 'search_count', [$domain]);
    }

    public function all(string $model, array $domain, array $fields, string $order = 'id asc'): array
    {
        $rows = [];
        $lastId = 0;
        do {
            $batch = $this->search($model, [...$domain, ['id', '>', $lastId]], $fields, 'id asc', 250);
            array_push($rows, ...$batch);
            if ($batch) {
                $lastId = (int) end($batch)['id'];
            }
        } while (count($batch) === 250);
        if ($order === 'id desc') {
            $rows = array_reverse($rows);
        }
        return $rows;
    }

    public function create(string $model, array $values, array $context = []): int
    {
        return (int) $this->call($model, 'create', [$values], ['context' => $context]);
    }

    private function request(string $service, string $method, array $args): mixed
    {
        $curl = $this->connection ??= curl_init($this->url . '/jsonrpc');
        $id = $this->configureRequest($curl, $service, $method, $args);
        $multi = $this->multi ??= curl_multi_init();
        if (curl_multi_add_handle($multi, $curl) !== CURLM_OK) {
            throw new OdooError('network', 'Service Odoo temporairement indisponible.');
        }
        try {
            $this->runMulti($multi);
            return $this->decodeTransfer($id, $curl);
        } finally {
            curl_multi_remove_handle($multi, $curl);
        }
    }

    private function configureRequest(\CurlHandle $curl, string $service, string $method, array $args): string
    {
        $id = bin2hex(random_bytes(12));
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode([
                'jsonrpc' => '2.0', 'id' => $id, 'method' => 'call',
                'params' => compact('service', 'method', 'args'),
            ], JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 12,
        ]);
        return $id;
    }

    private function decodeTransfer(string $id, \CurlHandle $curl): mixed
    {
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status === 429) {
            $wait = defined('CURLINFO_RETRY_AFTER') ? (int) curl_getinfo($curl, CURLINFO_RETRY_AFTER) : 3;
            throw new OdooError('rate_limit', 'Odoo limite temporairement les requêtes. Réessayez dans un instant.', max(0, $wait));
        }
        $response = curl_multi_getcontent($curl);
        if (!is_string($response) || $status < 200 || $status >= 300) {
            error_log('Nexora HR: requete Odoo non aboutie (HTTP ' . $status . ').');
            throw new OdooError('network', 'Odoo est injoignable pour le moment. Réessayez après avoir vérifié la connexion.');
        }
        $body = json_decode($response, true);
        if (!is_array($body) || ($body['id'] ?? null) !== $id) {
            throw new OdooError('network', 'Le serveur configuré ne répond pas au protocole Odoo JSON-RPC.');
        }
        if (isset($body['error'])) {
            $data = $body['error']['data'] ?? [];
            $type = (string) ($data['name'] ?? '');
            $kind = match (true) {
                str_ends_with($type, '.AccessDenied'), str_ends_with($type, '.SessionExpiredException') => 'auth',
                str_ends_with($type, '.AccessError') => 'access',
                str_ends_with($type, '.MissingError') => 'missing',
                str_ends_with($type, '.ValidationError'), str_ends_with($type, '.UserError') => 'business',
                default => 'rpc',
            };
            $message = match ($kind) {
                'auth' => 'Odoo a refusé cet accès. Vérifiez la base et reconnectez-vous.',
                'access' => 'Votre compte Odoo ne dispose pas de cette autorisation.',
                'missing' => 'Cet enregistrement n’est plus disponible dans Odoo.',
                'business' => 'Odoo a refusé l’opération selon ses règles métier. Vérifiez les données et le statut dans Odoo.',
                default => 'Odoo n’a pas pu traiter cette demande. Vérifiez la configuration et les modules installés.',
            };
            throw new OdooError($kind, $message);
        }
        if (!array_key_exists('result', $body)) {
            throw new OdooError('network', 'Réponse Odoo incomplète.');
        }
        return $body['result'];
    }
}
