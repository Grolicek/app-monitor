<?php

declare(strict_types=1);

return [

    'module' => [
        'addresses' => 'Email addresses',
        'addresses.*' => 'Email address :position',
        'baseUrl' => 'Server address',
        'roomToken' => 'Conversation token',
        'botSecret' => 'Bot secret',
        'url' => 'Address',
        'secret' => 'Signing secret',
        'repository' => 'Repository',
        'project' => 'Project path',
        'token' => 'Access token',
        'fixRef' => 'Branch for fixes',
        'fixWorkflow' => 'Workflow file for fixes',
        'fixTriggerToken' => 'Pipeline trigger token for fixes',
        'host' => 'Host name',
        'port' => 'Port',
        'timeoutSeconds' => 'Give up after seconds',
        'expectedStatus' => 'Expected status code',
        'expectedText' => 'Expected text',
        'projectIds' => 'Projects',
        'projectIds.*' => 'Project :position',
        'environmentIds' => 'Environments',
        'environmentIds.*' => 'Environment :position',
        'includeServices' => 'Include services',
        'includeQueues' => 'Include queues',
        'includeRequests' => 'Include requests',
        'pushHost' => 'Zabbix server for sending',
        'pushPort' => 'Port of the Zabbix server',
        'pushHostName' => 'Name of the host in Zabbix',
    ],

    'secret_again' => 'Enter this again, because the address changed: :field',

    'name' => [
        'project' => 'Project name',
        'environment' => 'Environment name',
        'service' => 'Service name',
        'member' => 'Name',
        'self' => 'Your name',
        'workspace' => 'Workspace name',
    ],

];
