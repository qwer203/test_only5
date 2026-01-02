<?php
$_SERVER['DOCUMENT_ROOT'] = __DIR__;
require_once $_SERVER['DOCUMENT_ROOT'] . "/bitrix/modules/main/include/prolog_before.php";

\Bitrix\Main\Loader::includeModule('iblock');

$IBLOCK_ID = 1;
$CSV_PATH = __DIR__ . '/vacancy.csv';
$DELIM = ",";

$PROP_CODES = [
  'ACTIVITY','FIELD','OFFICE','EMAIL','LOCATION','TYPE','SALARY_TYPE','SALARY_VALUE',
  'REQUIRE','DUTY','CONDITIONS','SCHEDULE','DATE'
];

$propsMeta = [];
$rsProps = CIBlockProperty::GetList([], ['IBLOCK_ID' => $IBLOCK_ID]);
while ($p = $rsProps->Fetch()) {
    $code = (string)$p['CODE'];
    if ($code === '' || !in_array($code, $PROP_CODES, true)) {
        continue;
    }

    $propsMeta[$code] = [
        'ID' => (int)$p['ID'],
        'PROPERTY_TYPE' => $p['PROPERTY_TYPE'],
        'MULTIPLE' => $p['MULTIPLE'],
    ];
}

foreach ($PROP_CODES as $code) {
    if (!isset($propsMeta[$code])) {
        die("Property not found in IBLOCK_ID={$IBLOCK_ID}: {$code}\n");
    }
}

$enumCache = [];
foreach ($propsMeta as $code => $meta) {
    if ($meta['PROPERTY_TYPE'] !== 'L') continue;

    $rsEnum = CIBlockPropertyEnum::GetList(['SORT' => 'ASC'], ['PROPERTY_ID' => $meta['ID']]);
    while ($e = $rsEnum->Fetch()) {
        $enumCache[$code][trim($e['VALUE'])] = (int)$e['ID'];
    }
}

function enumIdOrCreate(string $code, string $value, array $propsMeta, array &$enumCache): int {
    $value = trim($value);
    if ($value === '') return 0;

    if (isset($enumCache[$code][$value])) {
        return $enumCache[$code][$value];
    }

    $ibpenum = new CIBlockPropertyEnum();
    $newId = $ibpenum->Add([
        'PROPERTY_ID' => $propsMeta[$code]['ID'],
        'VALUE' => $value,
    ]);
    if (!$newId) {
        throw new RuntimeException("Failed add enum: {$code}='{$value}'");
    }

    $enumCache[$code][$value] = (int)$newId;
    return (int)$newId;
}

$el = new CIBlockElement();

if (($handle = fopen($CSV_PATH, "r")) === false) {
    die("Cannot open {$CSV_PATH}\n");
}

$row = 0;
while (($data = fgetcsv($handle, 0, $DELIM)) !== false) {
    $row++;
    if ($row === 1) continue; 

    $PROP = [];
    $PROP['OFFICE']       = trim($data[1] ?? '');
    $PROP['LOCATION']     = trim($data[2] ?? '');
    $NAME                 = trim($data[3] ?? 'Вакансия');
    $PROP['REQUIRE']      = trim($data[4] ?? '');
    $PROP['DUTY']         = trim($data[5] ?? '');
    $PROP['CONDITIONS']   = trim($data[6] ?? '');
    $PROP['SALARY_VALUE'] = trim($data[7] ?? '');
    $PROP['TYPE']         = trim($data[8] ?? '');
    $PROP['ACTIVITY']     = trim($data[9] ?? '');
    $PROP['SCHEDULE']     = trim($data[10] ?? '');
    $PROP['FIELD']        = trim($data[11] ?? '');
    $PROP['EMAIL']        = trim($data[12] ?? '');
    $PROP['DATE']         = date('d.m.Y');

    foreach ($PROP as $code => &$val) {
        $val = trim((string)$val);
        $val = str_replace('\n', '', $val);

        if ($val === '' || $val === '-') {
            $val = '';
            continue;
        }

        if ($propsMeta[$code]['PROPERTY_TYPE'] === 'L') {
            $enumId = enumIdOrCreate($code, $val, $propsMeta, $enumCache);
            $val = $enumId ?: '';
        }
    }
    unset($val);

    $arFields = [
        "MODIFIED_BY" => 1,         
        "IBLOCK_ID" => $IBLOCK_ID,
        "NAME" => $NAME,
        "ACTIVE" => "Y",
        "PROPERTY_VALUES" => $PROP,
    ];

    $id = $el->Add($arFields);
    if ($id) {
        echo "OK row={$row} -> ID={$id}\n";
    } else {
        echo "ERR row={$row}: " . $el->LAST_ERROR . "\n";
    }
}
fclose($handle);
