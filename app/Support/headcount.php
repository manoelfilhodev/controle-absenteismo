<?php
declare(strict_types=1);

const HEADCOUNT_COLUMNS = ['CHAPA', 'TURNO', 'Admissão', 'Cargo', 'Setor', 'NOME', 'Crachá do responsável', 'Responsável'];
const HEADCOUNT_REQUIRED = ['CHAPA', 'NOME', 'TURNO', 'SETOR', 'CRACHA DO RESPONSAVEL', 'RESPONSAVEL'];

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
        $rows = $active->rangeToArray('A1:'.$right.$last, '', false, false);
        $columns = array_map(fn($header)=>spreadsheetKey((string)$header), $rows[0] ?? []);
        $admissionColumn = array_search('ADMISSAO',$columns,true);
        if ($admissionColumn !== false) {
            foreach ($rows as $index=>&$row) {
                if ($index>0 && (is_int($row[$admissionColumn]) || is_float($row[$admissionColumn]))) {
                    $serial = $row[$admissionColumn];
                    if ($serial < 1 || $serial >= 2958466) throw new DomainException('Data de admissão inválida na linha '.($index+1).'.');
                    $row[$admissionColumn] = PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($serial)->format('Y-m-d');
                }
            }
            unset($row);
        }
        return $rows;
    } finally {
        $book->disconnectWorksheets();
    }
}

function parseHeadcount(array $rows, ?int $providerId = null): array
{
    $keys = HEADCOUNT_REQUIRED;
    if ($providerId!==null) array_shift($keys);
    $header = array_map(fn($value)=>spreadsheetKey((string)$value), array_shift($rows) ?? []);
    $aliases = ['CRACHA'=>'CHAPA','MATRICULA'=>'CHAPA','COLABORADOR'=>'NOME','LOCAL'=>'SETOR',
        'LIDER RESPONSAVEL'=>'RESPONSAVEL','NOME DO RESPONSAVEL'=>'RESPONSAVEL',
        'CHAPA DO RESPONSAVEL'=>'CRACHA DO RESPONSAVEL','CRACHA DO LIDER'=>'CRACHA DO RESPONSAVEL'];
    $header = array_map(fn($value)=>$aliases[$value] ?? $value, $header);
    $positions = $providerId===null ? [] : [null];
    foreach ($keys as $key) {
        $matches = array_keys($header,$key,true);
        if (count($matches)!==1) throw new DomainException('Inclua uma coluna com o nome '.$key.' na primeira linha.');
        $positions[] = $matches[0];
    }
    $admissionColumn = optionalHeadcountColumn($header, 'ADMISSAO');
    $jobColumn = optionalHeadcountColumn($header, 'CARGO');
    $people = [];
    $teams = [];
    foreach ($rows as $index=>$row) {
        [$badge,$name,$shift,$area,$ownerBadge,$owner] = array_map(fn($column)=>trim((string)($row[$column] ?? '')), $positions);
        $admission = $admissionColumn===null ? '' : trim((string)($row[$admissionColumn] ?? ''));
        $job = $jobColumn===null ? '' : trim((string)($row[$jobColumn] ?? ''));
        if ($badge==='' && $name==='' && $shift==='' && $area==='' && $ownerBadge==='' && $owner==='' && $admission==='' && $job==='') continue;
        $rowNumber = $index+2;
        $validIdentifier = $providerId!==null || badge($badge);
        if (!$validIdentifier || !badge($ownerBadge) || $name==='' || $shift==='' || $area==='' || $owner===''
            || mb_strlen($name)>190 || mb_strlen($shift)>16 || mb_strlen($area)>150 || mb_strlen($owner)>150) {
            throw new DomainException('Confira os dados na linha '.$rowNumber.'. Preencha a identificação, a equipe e os dados do responsável.');
        }
        $date = $admissionColumn===null ? null : headcountAdmission($admission,$rowNumber);
        $key = $providerId===null ? 'chapa:'.$badge : 'terceiro:'.$providerId.':'.hash('sha256',spreadsheetKey($name).'|'.$date);
        $team = 'responsavel:'.$ownerBadge;
        if (isset($people[$key])) {
            $label = $providerId===null ? 'Chapa repetida' : 'Nome e data de admissão repetidos';
            throw new DomainException($label.' na linha '.$rowNumber.'.');
        }
        if (isset($teams[$team]) && spreadsheetKey($teams[$team])!==spreadsheetKey($owner)) {
            throw new DomainException('O crachá do responsável tem nomes diferentes. Confira a linha '.$rowNumber.'.');
        }
        $teams[$team] = $owner;
        if (mb_strlen($job)>150) throw new DomainException('Cargo acima de 150 caracteres na linha '.$rowNumber.'.');
        $person = [$key,$name,$team,headerCell($shift),$area];
        if ($admissionColumn!==null) $person['admitted_on'] = $date;
        if ($jobColumn!==null) $person['job_title'] = $job==='' ? null : $job;
        $people[$key] = $person;
    }
    if (!$people) throw new DomainException('Nenhum colaborador encontrado.');
    return [$people,$teams];
}

function optionalHeadcountColumn(array $header, string $name): ?int
{
    $matches = array_keys($header,$name,true);
    if (count($matches)>1) throw new DomainException('Coluna repetida: '.$name.'.');
    return $matches[0] ?? null;
}

function headcountAdmission(string $value, int $row): ?string
{
    if ($value==='') return null;
    foreach (['Y-m-d','d/m/Y'] as $format) {
        $date = DateTimeImmutable::createFromFormat('!'.$format,$value);
        if ($date && $date->format($format)===$value && (int)$date->format('Y')>=1900) return $date->format('Y-m-d');
    }
    throw new DomainException('Data de admissão inválida na linha '.$row.'. Use DD/MM/AAAA.');
}

function teamNames(PDO $db): array
{
    return json_decode(sql($db,"SELECT value FROM settings WHERE name='team_names'")->fetchColumn() ?: '[]',true);
}

function teamName(array $names, ?string $team): string
{
    return rosterLabel($names[$team] ?? $team);
}

function headcountTemplate(bool $thirdParty = false): Symfony\Component\HttpFoundation\StreamedResponse
{
    $book = new PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $book->getActiveSheet();
    $sheet->setTitle('Headcount');
    $columns = HEADCOUNT_COLUMNS;
    if ($thirdParty) array_shift($columns);
    $sheet->fromArray([$columns]);
    $sheet->freezePane('A2');
    $sheet->setShowGridlines(false);
    $header = $thirdParty ? 'A1:G1' : 'A1:H1';
    $sheet->getStyle($header)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
    $sheet->getStyle($header)->getFill()->setFillType('solid')->getStartColor()->setRGB('233B50');
    if (!$thirdParty) $sheet->getStyle('A:A')->getNumberFormat()->setFormatCode('@');
    $sheet->getStyle($thirdParty ? 'F:F' : 'G:G')->getNumberFormat()->setFormatCode('@');
    $sheet->getStyle($thirdParty ? 'B:B' : 'C:C')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
    $widths = $thirdParty
        ? ['A'=>14,'B'=>16,'C'=>32,'D'=>25,'E'=>35,'F'=>25,'G'=>35]
        : ['A'=>16,'B'=>14,'C'=>16,'D'=>32,'E'=>25,'F'=>35,'G'=>25,'H'=>35];
    foreach ($widths as $column=>$width) $sheet->getColumnDimension($column)->setWidth($width);
    return response()->streamDownload(
        fn() => (new PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output'),
        $thirdParty ? 'Modelo_Terceiros.xlsx' : 'Modelo_Headcount.xlsx',
        ['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
    );
}
