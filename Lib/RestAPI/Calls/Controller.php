<?php

declare(strict_types=1);

namespace Modules\ModuleCallControl\Lib\RestAPI\Calls;

use MikoPBX\PBXCoreREST\Attributes\{
    ActionType,
    ApiDataSchema,
    ApiOperation,
    ApiParameterRef,
    ApiResource,
    ApiResponse,
    HttpMapping,
    ResourceSecurity,
    SecurityType
};
use MikoPBX\PBXCoreREST\Controllers\BaseRestController;

/**
 * Live calls.
 *
 * GET  /calls                calls, employee phones and transfer destinations
 * POST /calls/{id}:listen    {extension}
 * POST /calls/{id}:join      {extension}
 * POST /calls/{id}:transfer  {party, number}
 */
#[ApiResource(
    path: '/pbxcore/api/v3/module-call-control/calls',
    tags: ['Module Call Control - Calls'],
    description: 'module_call_control_ApiResourceCalls',
    processor: Processor::class
)]
#[HttpMapping(
    mapping: [
        'GET'  => ['getList'],
        'POST' => ['listen', 'join', 'transfer'],
    ],
    resourceLevelMethods: ['listen', 'join', 'transfer'],
    collectionLevelMethods: ['getList'],
    customMethods: ['listen', 'join', 'transfer'],
    idPattern: '[^/:]+'
)]
#[ResourceSecurity('module-call-control-calls', requirements: [SecurityType::LOCALHOST, SecurityType::BEARER_TOKEN])]
class Controller extends BaseRestController
{
    protected string $processorClass = Processor::class;

    #[ApiDataSchema(schemaClass: DataStructure::class, type: 'list')]
    #[ApiOperation(
        summary: 'module_call_control_ApiGetList',
        description: 'module_call_control_ApiGetListDesc',
        operationId: 'getCallControlCalls'
    )]
    #[ApiResponse(200, 'rest_response_200_list')]
    #[ApiResponse(401, 'rest_response_401_unauthorized')]
    public function getList(): void
    {
    }

    // The action type is explicit: the core guesses it from the method name otherwise.
    #[ResourceSecurity(
        'module-call-control-calls',
        action: ActionType::WRITE,
        requirements: [SecurityType::LOCALHOST, SecurityType::BEARER_TOKEN]
    )]
    #[ApiOperation(
        summary: 'module_call_control_ApiListen',
        description: 'module_call_control_ApiListenDesc',
        operationId: 'listenToCall'
    )]
    #[ApiParameterRef('extension', required: true)]
    #[ApiResponse(200, 'rest_response_200_get')]
    #[ApiResponse(401, 'rest_response_401_unauthorized')]
    #[ApiResponse(404, 'rest_response_404_not_found')]
    public function listen(): void
    {
    }

    #[ResourceSecurity(
        'module-call-control-calls',
        action: ActionType::WRITE,
        requirements: [SecurityType::LOCALHOST, SecurityType::BEARER_TOKEN]
    )]
    #[ApiOperation(
        summary: 'module_call_control_ApiJoin',
        description: 'module_call_control_ApiJoinDesc',
        operationId: 'joinCall'
    )]
    #[ApiParameterRef('extension', required: true)]
    #[ApiResponse(200, 'rest_response_200_get')]
    #[ApiResponse(401, 'rest_response_401_unauthorized')]
    #[ApiResponse(404, 'rest_response_404_not_found')]
    public function join(): void
    {
    }

    #[ResourceSecurity(
        'module-call-control-calls',
        action: ActionType::WRITE,
        requirements: [SecurityType::LOCALHOST, SecurityType::BEARER_TOKEN]
    )]
    #[ApiOperation(
        summary: 'module_call_control_ApiTransfer',
        description: 'module_call_control_ApiTransferDesc',
        operationId: 'transferCall'
    )]
    #[ApiParameterRef('party', required: true)]
    #[ApiParameterRef('number', required: true)]
    #[ApiResponse(200, 'rest_response_200_get')]
    #[ApiResponse(401, 'rest_response_401_unauthorized')]
    #[ApiResponse(404, 'rest_response_404_not_found')]
    public function transfer(): void
    {
    }
}
