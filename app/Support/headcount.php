<?php
declare(strict_types=1);

const HEADCOUNT_COLUMNS = ['Chapa', 'Nome', 'Turno', 'Setor', 'Crachá do responsável', 'Responsável'];

function spreadsheetKey(string $text): string
{
    return strtr(headerCell($text), ['Á'=>'A','À'=>'A','Ã'=>'A','Â'=>'A','É'=>'E','Ê'=>'E','Í'=>'I',
        'Ó'=>'O','Ô'=>'O','Õ'=>'O','Ú'=>'U','Ç'=>'C']);
}

function spreadsheetRows(string $path): array
{
    $archive = new ZipArchive();
    if ($archive->open($path) !== true) throw new DomainException('Selecione uma planilha Excel .xlsx válida.');
    try {
        $size = 0;
        if ($archive->numFiles > 300) throw new DomainException('O arquivo contém itens demais para uma planilha de headcount.');
        for ($index=0; $index<$archive->numFiles; $index++) {
            $size += (int)$archive->statIndex($index)['size'];
            if ($size>30_000_000) throw new DomainException('O conteúdo da planilha excede o limite de importação.');
        }
    } finally {
        $archive->close();
    }

    $reader = new PhpOffice\PhpSpreadsheet\Reader\Xlsx();
    $sheets = $reader->listWorksheetNames($path);
    if (!$sheets) throw new DomainException('A planilha está sem abas.');
    $sheet = in_array('Headcount',$sheets,true) ? 'Headcount' : $sheets[0];
    $reader->setLoadSheetsOnly([$sheet]);
    $book = $reader->load($path);
    try {
        $active = $book->getSheet(0);
        $last = $active->getHighestDataRow();
        if ($last>10001) throw new DomainException('Importe até 10.000 colaboradores por arquivo.');
        $right = $active->getHighestDataColumn();
        if (PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($right)>100) {
            throw new DomainException('A aba de headcount excede o limite de 100 colunas.');
        }
        return $active->rangeToArray('A1:'.$right.$last, '', false, false);
    } finally {
        $book->disconnectWorksheets();
    }
}

function parseHeadcount(array $rows): array
{
    $keys = array_map('spreadsheetKey', HEADCOUNT_COLUMNS);
    $header = array_map(fn($value)=>spreadsheetKey((string)$value), array_shift($rows) ?? []);
    $aliases = ['CRACHA'=>'CHAPA','MATRICULA'=>'CHAPA','COLABORADOR'=>'NOME','LOCAL'=>'SETOR',
        'LIDER RESPONSAVEL'=>'RESPONSAVEL','NOME DO RESPONSAVEL'=>'RESPONSAVEL',
        'CHAPA DO RESPONSAVEL'=>'CRACHA DO RESPONSAVEL','CRACHA DO LIDER'=>'CRACHA DO RESPONSAVEL'];
    $header = array_map(fn($value)=>$aliases[$value] ?? $value, $header);
    $positions = [];
    foreach ($keys as $index=>$key) {
        $matches = array_keys($header,$key,true);
        if (count($matches)!==1) throw new DomainException('Inclua uma coluna com o nome '.HEADCOUNT_COLUMNS[$index].' na primeira linha.');
        $positions[] = $matches[0];
    }
    $people = [];
    $teams = [];
    foreach ($rows as $index=>$row) {
        [$badge,$name,$shift,$area,$ownerBadge,$owner] = array_map(fn($column)=>trim((string)($row[$column] ?? '')), $positions);
        if ($badge==='' && $name==='' && $shift==='' && $area==='' && $ownerBadge==='' && $owner==='') continue;
        $rowNumber = $index+2;
        if (!badge($badge) || !badge($ownerBadge) || $name==='' || $shift==='' || $area==='' || $owner===''
            || mb_strlen($name)>190 || mb_strlen($shift)>16 || mb_strlen($area)>150 || mb_strlen($owner)>150) {
            throw new DomainException('Confira os dados na linha '.$rowNumber.'. Use crachás numéricos e preencha as seis colunas.');
        }
        $key = 'chapa:'.$badge;
        $team = 'responsavel:'.$ownerBadge;
        if (isset($people[$key])) throw new DomainException('Chapa de colaborador repetida na linha '.$rowNumber.'.');
        if (isset($teams[$team]) && spreadsheetKey($teams[$team])!==spreadsheetKey($owner)) {
            throw new DomainException('O crachá do responsável tem nomes diferentes. Confira a linha '.$rowNumber.'.');
        }
        $teams[$team] = $owner;
        $people[$key] = [$key,$name,$team,headerCell($shift),$area];
    }
    if (!$people) throw new DomainException('Nenhum colaborador encontrado.');
    return [$people,$teams];
}

function teamNames(PDO $db): array
{
    return json_decode(sql($db,"SELECT value FROM settings WHERE name='team_names'")->fetchColumn() ?: '[]',true);
}

function teamName(array $names, ?string $team): string
{
    return $names[$team] ?? $team ?? '';
}

function headcountTemplate(): Symfony\Component\HttpFoundation\StreamedResponse
{
    $book = new PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $book->getActiveSheet();
    $sheet->setTitle('Headcount');
    $sheet->fromArray([HEADCOUNT_COLUMNS]);
    $sheet->freezePane('A2');
    $sheet->setShowGridlines(false);
    $sheet->getStyle('A1:F1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
    $sheet->getStyle('A1:F1')->getFill()->setFillType('solid')->getStartColor()->setRGB('233B50');
    $sheet->getStyle('A:A')->getNumberFormat()->setFormatCode('@');
    $sheet->getStyle('E:E')->getNumberFormat()->setFormatCode('@');
    foreach (['A'=>16,'B'=>35,'C'=>14,'D'=>25,'E'=>25,'F'=>35] as $column=>$width) {
        $sheet->getColumnDimension($column)->setWidth($width);
    }
    return response()->streamDownload(
        fn() => (new PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output'),
        'Modelo_Headcount.xlsx',
        ['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
    );
}
