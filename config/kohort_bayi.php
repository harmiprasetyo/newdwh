<?php
return [
    'debug' => env('KOHORT_BAYI_DEBUG', false),
    'timezone' => 'Asia/Jakarta',
    // Jam 00:00:00 pada sumber belum dapat dibedakan dari nilai default.
    'accept_midnight_birth' => false,
    'observation' => [
        'birth_time' => '57715-5', 'birth_weight' => '8339-4',
        'birth_length' => '89269-5', 'weight' => '29463-7', 'length' => '8302-2',
    ],
    'procedures' => ['PC000003','PC000001','PC000002','431868002','448883004','400984005','408988007'],
    'vaccines' => [
        'VG19' => 'bcg', 'VG89' => 'polio', 'VG122' => 'rv',
        'VG152' => 'pcv', 'VG107' => 'dpt', '93001282' => 'dpt',
        '93008995' => 'hb',
    ],
    'idl' => ['hb0','bcg','polio1','dpt1','pcv1','rv1','polio2','dpt2','pcv2','rv2','polio3','dpt3','polio4','ipv1','mr'],
    'vaccine_columns' => [
        'hb0'=>'HBO','bcg'=>'BCG','polio1'=>'Polio1','dpt1'=>'DPT HB Hib 1',
        'pcv1'=>'PCV1','rv1'=>'ROTAVIRUS 1','polio2'=>'Polio 2','dpt2'=>'DPT HB Hib 2',
        'pcv2'=>'PCV2','rv2'=>'RV2','polio3'=>'Polio 3','dpt3'=>'DPT HB Hib 3',
        'polio4'=>'Polio 4','rv3'=>'RV3','mr'=>'Campak rubella (MR)','ipv1'=>'IPV1',
        'ipv2'=>'ipv2','idl'=>'IDL','pcv3'=>'PCV3','dpt4'=>'DPT-HB-HIB 4','mr2'=>'MR2','ibl'=>'IBL',
    ],
];
