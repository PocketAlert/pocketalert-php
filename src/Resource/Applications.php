<?php

declare(strict_types=1);

namespace PocketAlert\Resource;

use PocketAlert\Internal\Data;
use PocketAlert\Internal\Params;
use PocketAlert\Internal\RequestBody;
use PocketAlert\Internal\Transport;
use PocketAlert\Level;
use PocketAlert\Model\Application;

final class Applications
{
    /**
     * @internal use {@see \PocketAlert\Client::$applications}
     */
    public function __construct(private readonly Transport $transport) {}

    /**
     * @return list<Application>
     */
    public function list(): array
    {
        return array_map(
            Application::fromArray(...),
            Data::expectObjects($this->transport->request('GET', '/v1/applications')),
        );
    }

    public function get(string $tid): Application
    {
        return Application::fromArray(Data::expectObject(
            $this->transport->request('GET', Params::path('/v1/applications/%s', $tid)),
        ));
    }

    /**
     * @param string|null $color hex color, e.g. "#FF5733"
     * @param Level|int|null $defaultLevel level used when a message sets none
     */
    public function create(
        string $name,
        ?string $description = null,
        ?string $color = null,
        ?string $icon = null,
        Level|int|null $defaultLevel = null,
        ?bool $isActive = null,
    ): Application {
        $body = self::body($name, $description, $color, $icon, $defaultLevel, $isActive);

        return Application::fromArray(Data::expectObject(
            $this->transport->request('POST', '/v1/applications', body: RequestBody::json($body)),
        ));
    }

    /**
     * Changes only the fields that are passed. The API currently skips isActive: false
     * and empty strings here, so an application cannot be deactivated through update().
     *
     * @param Level|int|null $defaultLevel level used when a message sets none
     */
    public function update(
        string $tid,
        ?string $name = null,
        ?string $description = null,
        ?string $color = null,
        ?string $icon = null,
        Level|int|null $defaultLevel = null,
        ?bool $isActive = null,
    ): void {
        $body = self::body($name, $description, $color, $icon, $defaultLevel, $isActive);

        $this->transport->send('PUT', Params::path('/v1/applications/%s', $tid), body: RequestBody::json($body));
    }

    public function delete(string $tid): void
    {
        $this->transport->send('DELETE', Params::path('/v1/applications/%s', $tid));
    }

    /**
     * @return array<string, mixed>
     */
    private static function body(
        ?string $name,
        ?string $description,
        ?string $color,
        ?string $icon,
        Level|int|null $defaultLevel,
        ?bool $isActive,
    ): array {
        return Params::compact([
            'name' => $name,
            'description' => $description,
            'color' => $color,
            'icon' => $icon,
            'default_level' => $defaultLevel !== null ? Params::priority($defaultLevel) : null,
            'is_active' => $isActive,
        ]);
    }
}
