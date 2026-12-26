<?php

declare(strict_types=1);

namespace PocketAlert\Resource;

use PocketAlert\Internal\Data;
use PocketAlert\Internal\Params;
use PocketAlert\Internal\RequestBody;
use PocketAlert\Internal\Transport;
use PocketAlert\Model\Device;

final class Devices
{
    /**
     * @internal use {@see \PocketAlert\Client::$devices}
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * @return list<Device>
     */
    public function list(): array
    {
        return array_map(
            Device::fromArray(...),
            Data::expectObjects($this->transport->request('GET', '/v1/devices')),
        );
    }

    public function get(string $tid): Device
    {
        return Device::fromArray(Data::expectObject(
            $this->transport->request('GET', Params::path('/v1/devices/tid/%s', $tid)),
        ));
    }

    /**
     * Renames a device. The API ignores an empty name.
     */
    public function update(string $tid, string $name): void
    {
        $this->transport->send('PUT', Params::path('/v1/devices/%s', $tid), body: RequestBody::json(['name' => $name]));
    }

    public function delete(string $tid): void
    {
        $this->transport->send('DELETE', Params::path('/v1/devices/%s', $tid));
    }
}
