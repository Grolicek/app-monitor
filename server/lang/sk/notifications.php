<?php

declare(strict_types=1);

return [

    'reason' => [
        'opened' => 'Nový problém',
        'worsened' => 'Zhoršenie',
        'reopened' => 'Problém sa vrátil',
        'reminder' => 'Stále otvorené',
        'escalated' => 'Vyžaduje pozornosť',
        'resolved' => 'Vyriešené',
        'digest' => 'Denný súhrn',
        'issue_flood' => 'Príliš veľa nových issues',
        'test' => 'Skúšobná správa',
    ],

    'severity' => [
        'warning' => 'Varovanie',
        'critical' => 'Kritické',
    ],

    'summary' => [
        'opened' => 'Tento kritický problém sa začal :time.',
        'worsened' => 'Tento problém je kritický a otvorený od :time.',
        'reopened' => 'Tento problém bol vyriešený a vrátil sa :time.',
        'reminder' => 'Tento kritický problém nikto neprevzal a je otvorený: :duration.',
        'escalated' => 'Tento kritický problém nikto neprevzal, čas od upozornenia: :duration.',
        'resolved' => 'Problém sa skončil, trval: :duration.',
        'resolved_by_person' => ':name označil problém za vyriešený, trval: :duration.',
    ],

    'digest' => [
        'title' => '{1} :count otvorený problém|[2,4] :count otvorené problémy|[5,*] :count otvorených problémov',
        'summary' => 'Kritické: :critical. Varovania: :warning. Nové od posledného pracovného dňa: :new.',
        'more' => 'Zoznam ukazuje :shown najdôležitejších, ďalšie nájdete v aplikácii: :count.',
        'open_since' => 'otvorené od :time',
        'note' => '{1} videné raz, otvorené od :time|[2,4] videné :count razy, otvorené od :time|[5,*] videné :count ráz, otvorené od :time',
    ],

    'issue_flood' => [
        'title' => 'Nové issues pre projekt :project sú pozastavené',
        'summary' => 'Projekt dosiahol limit nových issues za hodinu, ktorý je :limit. Ďalšie problémy zostávajú viditeľné v zozname problémov.',
    ],

    'test' => [
        'title' => 'Kanál :name funguje',
        'summary' => 'Túto správu dostávate, lebo niekto vyskúšal kanál. Nemusíte nič robiť.',
    ],

    'fact' => [
        'project' => 'Projekt',
        'environment' => 'Prostredie',
        'service' => 'Služba',
        'started' => 'Začiatok',
        'occurrences' => 'Výskyty',
        'occurrences_value' => '{1} raz|[2,4] :count razy|[5,*] :count ráz',
        'release' => 'Verzia',
        'error' => 'Chyba',
        'location' => 'Miesto',
        'affected' => 'Ovplyvňuje aj',
    ],

    'time_format' => 'D. M. YYYY HH:mm',
    'open' => 'Otvoriť problém',
    'open_list' => 'Otvoriť zoznam problémov',
    'footer' => 'Správu poslal :product. Kanály spravuje vlastník pracovného priestoru v nastaveniach.',

];
