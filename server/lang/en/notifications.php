<?php

declare(strict_types=1);

return [

    'reason' => [
        'opened' => 'New problem',
        'worsened' => 'Got worse',
        'reopened' => 'Problem returned',
        'reminder' => 'Still open',
        'escalated' => 'Needs attention',
        'resolved' => 'Resolved',
        'digest' => 'Daily summary',
        'issue_flood' => 'Too many new issues',
        'test' => 'Test message',
    ],

    'severity' => [
        'warning' => 'Warning',
        'critical' => 'Critical',
    ],

    'summary' => [
        'opened' => 'This critical problem started on :time.',
        'worsened' => 'This problem has become critical. It has been open since :time.',
        'reopened' => 'This problem was resolved and came back on :time.',
        'reminder' => 'This critical problem has been open for :duration and nobody has acknowledged it.',
        'escalated' => 'Nobody has acknowledged this critical problem for :duration.',
        'resolved' => 'The problem ended after :duration.',
        'resolved_by_person' => ':name marked the problem as resolved after :duration.',
    ],

    'digest' => [
        'title' => '{1} :count open problem|[2,*] :count open problems',
        'summary' => 'Critical problems: :critical. Warnings: :warning. New since the last working day: :new.',
        'more' => '{1} The list shows the :shown most important ones and leaves out :count more.|[2,*] The list shows the :shown most important ones and leaves out :count more.',
        'open_since' => 'open since :time',
        'note' => '{1} seen once, open since :time|[2,*] seen :count times, open since :time',
    ],

    'issue_flood' => [
        'title' => 'New issues are paused for :project',
        'summary' => 'The project reached its limit of :limit new issues per hour. Further problems stay visible in the list of problems.',
    ],

    'test' => [
        'title' => 'The channel :name works',
        'summary' => 'You receive this message because somebody tested the channel. There is nothing to do.',
    ],

    'fact' => [
        'project' => 'Project',
        'environment' => 'Environment',
        'service' => 'Service',
        'started' => 'Started',
        'occurrences' => 'Seen',
        'occurrences_value' => '{1} once|[2,*] :count times',
        'release' => 'Release',
        'error' => 'Error',
        'location' => 'Location',
        'affected' => 'Also affected',
    ],

    'time_format' => 'D MMM YYYY, HH:mm',
    'open' => 'Open the problem',
    'open_list' => 'Open the list of problems',
    'footer' => 'Sent by :product. An owner of the workspace manages the channels in the settings.',

];
