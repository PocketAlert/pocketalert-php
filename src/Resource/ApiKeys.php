<?php

declare(strict_types=1);

namespace PocketAlert\Resource;

use PocketAlert\Internal\Data;
use PocketAlert\Internal\Params;
use PocketAlert\Internal\RequestBody;
use PocketAlert\Internal\Transport;
use PocketAlert\Model\ApiKey;
use PocketAlert\Model\ApiKeyCreated;

final class ApiKeys
{
    /**
     * @internal use {@see \PocketAlert\Client::$apiKeys}
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * @return list<ApiKey>
     */
    public function list(): array
    {
        return array_map(
            ApiKey::fromArray(...),
            Data::expectObjects($this->transport->request('GET', '/v1/apikeys')),
        );
    }

    public function create(string $name): ApiKeyCreated
    {
        return ApiKeyCreated::fromArray(Data::expectObject(
            $this->transport->request('POST', '/v1/apikeys', body: RequestBody::json(['name' => $name])),
        ));
    }

    /**
     * Revokes an API key.
     */
    public function delete(string $tid): void
    {
        $this->transport->send('DELETE', Params::path('/v1/apikeys/%s', $tid));
    }
}
