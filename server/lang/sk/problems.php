<?php

declare(strict_types=1);

return [

    'title' => [
        'silence' => ':service mlčí',
        'health_critical' => ':service hlási poruchu',
        'health_critical_named' => ':service hlási poruchu: :checks',
        'health_warning' => ':service hlási varovanie',
        'health_warning_named' => ':service hlási varovanie: :checks',
        'stuck_queue' => 'Front :queue sa nehýbe',
        'failed_job' => 'Úloha :job zlyhala',
        'task_failed' => 'Plánovaná úloha :task zlyhala',
        'task_missed' => 'Plánovaná úloha :task sa nespustila',
        'task_unfinished' => 'Plánovaná úloha :task sa nedokončila',
        'server_errors' => 'Veľa požiadaviek sa končí chybou servera',
        'slow_route' => ':route je pomalá',
        'certificate' => 'Kontrola certifikátu :check vyžaduje pozornosť',
        'check' => 'Kontrola :check zlyháva',
    ],

    'fact' => [
        'last_contact' => 'Posledný kontakt',
        'expected_every' => 'Očakávaný interval',
        'waiting' => 'Čakajúce úlohy',
        'reserved' => 'Bežiace úlohy',
        'oldest_due' => 'Najstaršia úloha čaká',
        'last_heartbeat' => 'Posledný signál spracovania',
        'queue' => 'Front',
        'attempt' => 'Pokus',
        'host' => 'Server',
        'recent_count' => 'Za posledných :minutes minút',
        'happened_in' => 'Vzniklo v',
        'schedule' => 'Plán',
        'last_run' => 'Posledné spustenie',
        'last_start' => 'Začiatok behu',
        'due' => 'Mala sa spustiť',
        'failures_in_a_row' => 'Zlyhania a vynechania za sebou',
        'server_errors' => 'Chyby servera',
        'requests' => 'Požiadavky',
        'share' => 'Podiel',
        'route' => 'Najviac zasiahnutá adresa',
        'slowest' => 'Najpomalších 5 % trvá viac ako',
        'limit' => 'Limit',
        'result' => 'Výsledok',
        'last_check' => 'Naposledy overené',
    ],

    'decimal_mark' => ',',
    'percent' => ':value %',
    'time_format' => 'D. M. YYYY HH:mm z',

];
