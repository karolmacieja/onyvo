<?php

namespace App\Panel\Crud;

final class CrudRegistry
{
    public const RESOURCES = [
        'szablony' => VoucherTemplateResource::class,
        'nagrody' => RewardResource::class,
        'misje' => MissionResource::class,
        'stanowiska' => BookingResourceResource::class,
        'spolki' => LegalEntityResource::class,
        'lokale' => LocationResource::class,
        'grupy-pracownicze' => EmployeeGroupResource::class,
    ];

    public static function make(string $key): CrudResource
    {
        $class = self::RESOURCES[$key] ?? abort(404);

        return new $class;
    }
}
