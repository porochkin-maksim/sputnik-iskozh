<?php declare(strict_types=1);

namespace App\Services\OData;

use Core\Contracts\ODataGatewayInterface;

abstract class ODataLocator
{
    private static ODataGatewayInterface $api;

    public static function api(ODataConfig $config): ODataGatewayInterface
    {
        if ( ! isset(self::$api)) {
            self::$api = new ODataApi($config);
        }

        return self::$api;
    }
}