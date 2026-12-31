<?php

declare(strict_types=1);

namespace Modules\ModuleCallControl\Lib\RestAPI\Calls;

use MikoPBX\PBXCoreREST\Lib\Common\AbstractDataStructure;
use MikoPBX\PBXCoreREST\Lib\Common\OpenApiSchemaProvider;

/**
 * OpenAPI description of the Calls resource.
 */
class DataStructure extends AbstractDataStructure implements OpenApiSchemaProvider
{
    public static function getListItemSchema(): array
    {
        return ['type' => 'object', 'properties' => self::getParameterDefinitions()['response']];
    }

    public static function getDetailSchema(): array
    {
        return self::getListItemSchema();
    }

    public static function getRelatedSchemas(): array
    {
        return [];
    }

    public static function getParameterDefinitions(): array
    {
        return [
            'request' => [
                'extension' => [
                    'type'        => 'string',
                    'description' => 'module_call_control_ApiParamExtension',
                    'maxLength'   => 32,
                    'example'     => '101',
                ],
                'party' => [
                    'type'        => 'string',
                    'description' => 'module_call_control_ApiParamParty',
                    'enum'        => ['src', 'dst'],
                    'example'     => 'src',
                ],
                'number' => [
                    'type'        => 'string',
                    'description' => 'module_call_control_ApiParamNumber',
                    'pattern'     => '^[0-9*#+]{1,32}$',
                    'example'     => '102',
                ],
            ],
            'response' => [
                'calls' => [
                    'type'        => 'array',
                    'description' => 'module_call_control_ApiSchemaCalls',
                    'items'       => ['type' => 'object'],
                    'readOnly'    => true,
                ],
                'extensions' => [
                    'type'        => 'array',
                    'description' => 'module_call_control_ApiSchemaExtensions',
                    'items'       => ['type' => 'object'],
                    'readOnly'    => true,
                ],
                'destinations' => [
                    'type'        => 'array',
                    'description' => 'module_call_control_ApiSchemaDestinations',
                    'items'       => ['type' => 'object'],
                    'readOnly'    => true,
                ],
            ],
            'related' => [],
        ];
    }
}
