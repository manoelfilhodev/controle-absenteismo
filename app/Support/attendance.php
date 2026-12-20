<?php
declare(strict_types=1);

const STATUSES = [
    'PRESENTE' => 'Presente',
    'DAY_OFF_ANIVERSARIO' => 'DAY-OFF (Aniversário)',
    'ATESTADO' => 'Atestado',
    'DECLARACAO_HORAS' => 'Decla. horas',
    'BH' => 'BH',
    'ATRASO' => 'Atraso',
    'ATRASO_ROTEIRO' => 'Atraso roteiro',
    'DESLIGADO' => 'Desligado',
    'DESTAQUE' => 'Destaque',
    'DSR' => 'DSR',
    'EXAME_PERIODICO' => 'Exame periódico',
    'FALTA' => 'Falta',
    'FERIADO' => 'Feriado',
    'FERIAS' => 'Férias',
    'EMBARQUE_SEM_AUTORIZACAO' => 'Emb. s/ autorização',
    'ABONO' => 'Abono gestão',
    'FOLGA' => 'Folga',
    'SAIDA_ANTECIPADA' => 'Saída antecipada',
    'PEDIDO_SAIDA_BH' => 'Pedido saída BH',
    'SUSPENSAO' => 'Suspensão',
    'TREINAMENTO' => 'Treinamento',
    'AFASTAMENTO' => 'Afastado',
    'FORA_ESCALA' => 'Fora da escala',
];
function attendanceTotals(array $counts): array
{
    $absent = ($counts['FALTA'] ?? 0) + ($counts['ATESTADO'] ?? 0);
    $base = $absent + ($counts['PRESENTE'] ?? 0) + ($counts['TREINAMENTO'] ?? 0);
    return ['absent'=>$absent,'base'=>$base,'rate'=>$base ? 100*$absent/$base : null];
}

function absenceRate(?float $rate): string
{
    return $rate===null ? '—' : number_format($rate,1,',','.').'%';
}

function absenceAlertLimit(PDO $db): int
{
    return max(1,min(20,(int)(sql($db,"SELECT value FROM settings WHERE name='absence_alert_limit'")->fetchColumn() ?: 3)));
}

function clientQuery(string $query): string
{
    $prefix = Illuminate\Support\Facades\DB::connection()->getTablePrefix();
    if ($prefix==='') return $query;
    return preg_replace(
        '/\b(FROM|JOIN|INTO|UPDATE)\s+(accounts|people|closures|attendance_corrections|attendance|settings|providers|planned_leaves)\b/i',
        '$1 '.$prefix.'$2',
        $query
    );
}

function sql(PDO $db, string $query, array $values = []): PDOStatement
{
    $statement = $db->prepare(clientQuery($query));
    $statement->execute($values);
    return $statement;
}

function rosterLabel(?string $value): string
{
    return mb_strtoupper(trim($value ?? ''),'UTF-8');
}

function badge(string $value): bool
{
    return (bool)preg_match('/^[0-9]{1,20}$/D', $value);
}

function validDay(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
}

function headerCell(string $value): string
{
    return mb_strtoupper(preg_replace('/\s+/u', ' ', trim($value)));
}

function readRoster(string $path): array
{
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $columns = [];
    $people = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if (!str_starts_with($line, '|')) continue;
        $cells = array_map('trim', explode('|', trim($line, '|')));
        if (!$columns) {
            $titles = array_map('headerCell', $cells);
            $columns = array_flip($titles);
            foreach (['NOME', 'CHAPA', 'TURNO', 'LOCAL'] as $required) {
                if (!isset($columns[$required])) throw new DomainException('Coluna ausente: '.$required);
            }
            $leader = array_values(array_filter($titles, fn($title) => preg_match('/^L[IÍ]DER RESPONS/u', $title)));
            if (!$leader) throw new DomainException('Coluna de líder responsável ausente.');
            $columns['TEAM'] = $columns[$leader[0]];
            continue;
        }
        $name = $cells[$columns['NOME']] ?? '';
        if ($name === '' || preg_match('/^(---|TURNO [ABC] -)/i', $name)) continue;
        $team = $cells[$columns['TEAM']] ?? '';
        if ($team === '') $team = 'Sem líder cadastrado';
        $sourceBadge = $cells[$columns['CHAPA']] ?? '';
        $rawShift = headerCell($cells[$columns['TURNO']] ?? '');
        $shift = ['1'=>'A', '2'=>'B', '3'=>'C', '6X2 A'=>'A', '6X2 B'=>'B'][$rawShift] ?? $rawShift;
        $area = $cells[$columns['LOCAL']] ?? '';
        if ($shift === '' || mb_strlen($shift)>16 || mb_strlen($name)>190 || mb_strlen($team)>190 || mb_strlen($area)>150) {
            throw new DomainException('Há um colaborador com dados de cadastro inválidos.');
        }
        $key = badge($sourceBadge) ? 'chapa:'.$sourceBadge : 'cadastro:'.hash('sha256', headerCell($sourceBadge).'|'.headerCell($name));
        if (isset($people[$key])) throw new DomainException('Identificador duplicado no cadastro.');
        $people[$key] = [$key,$name,$team,$shift,$area];
    }
    if (!$people) throw new DomainException('Nenhum colaborador encontrado.');
    return $people;
}

function shiftRoster(PDO $db, array $user, string $shift, string $day): array
{
    return sql($db,'SELECT p.id,p.name,p.area,p.source_key,p.person_badge,p.job_title,p.provider_id,
        l.id AS planned_leave_id,l.status AS planned_status,l.returns_on AS planned_return
        FROM people p LEFT JOIN planned_leaves l ON l.person_id=p.id AND l.cancelled_at IS NULL
        AND l.starts_on<=? AND l.returns_on>?
        WHERE p.active=1 AND p.team=? AND p.shift=?
        AND NOT EXISTS (
            SELECT 1 FROM closures day_closure
            JOIN attendance prior_punch ON prior_punch.closure_id=day_closure.id
            WHERE day_closure.call_day=? AND prior_punch.person_id=p.id
              AND (day_closure.team<>p.team OR day_closure.shift<>p.shift)
        )
        ORDER BY p.name,p.id',
        [$day,$day,$user['team'],$shift,$day])->fetchAll();
}

function rosterVersion(array $people): string
{
    return hash('sha256', serialize($people));
}

function saveCall(PDO $db, array $user, string $day, string $shift, string $version, array $exceptions): int
{
    $db->beginTransaction();
    try {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql') {
            sql($db,'SELECT id FROM people WHERE active=1 AND team=? AND shift=? ORDER BY id FOR UPDATE',
                [$user['team'],$shift])->fetchAll();
        }
        $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : '';
        $current = sql($db,'SELECT team,active FROM accounts WHERE id=?'.$lock,[$user['id']])->fetch();
        if (!$current || !$current['active'] || $current['team']!==$user['team']) {
            throw new DomainException('Seu vínculo com a equipe mudou. Abra a chamada novamente.');
        }
        $people = shiftRoster($db, $user, $shift, $day);
        if (!$people || !hash_equals(rosterVersion($people), $version)) {
            throw new DomainException('A lista da equipe mudou. Confira a chamada e tente novamente.');
        }
        $byId = array_column($people,null,'id');
        foreach ($exceptions as $id => $status) {
            if (!isset($byId[$id]) || $byId[$id]['planned_status']!==null || !is_string($status)
                || ($status !== '' && !isset(STATUSES[$status]))) {
                throw new DomainException('Ocorrência inválida nesta equipe.');
            }
        }
        $recipients = sql($db, "SELECT value FROM settings WHERE name='recipients'")->fetchColumn() ?: '[]';
        sql($db, 'INSERT INTO closures (call_day,shift,team,author_id,author_name,saved_at,delivery,recipients)
            VALUES (?,?,?,?,?,?,?,?)', [$day,$shift,$user['team'],$user['id'],$user['name'],gmdate('Y-m-d H:i:s'),
                $recipients === '[]' ? 'disabled' : 'pending',$recipients]);
        $id = (int)$db->lastInsertId();
        $insert = $db->prepare(clientQuery('INSERT INTO attendance (closure_id,person_id,person_name,area,status,employment_kind) VALUES (?,?,?,?,?,?)'));
        foreach ($people as $person) {
            $insert->execute([$id,$person['id'],$person['name'],$person['area'],$person['planned_status'] ?? (($exceptions[$person['id']] ?? '') ?: 'PRESENTE'), $person['provider_id']===null ? 'own' : 'third']);
        }
        $db->commit();
        return $id;
    } catch (Throwable $error) {
        $db->rollBack();
        if ($error instanceof PDOException && in_array($error->errorInfo[1] ?? null, [1062,19],true)) {
            throw new DomainException('Essa equipe já fechou a chamada para esta data e turno.');
        }
        throw $error;
    }
}

function attendanceLocalTime(string $value): string
{
    return (new DateTimeImmutable($value, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m/Y H:i');
}

function smtpSetupProblem(): ?string
{
    if (config('mail.default')!=='smtp') return 'Configure MAIL_MAILER=smtp na hospedagem.';
    $missing = [];
    foreach (['host','username','password'] as $field) {
        if (!filled(config('mail.mailers.smtp.'.$field))) $missing[] = 'MAIL_'.strtoupper($field);
    }
    if (!filter_var(config('mail.from.address'),FILTER_VALIDATE_EMAIL)) $missing[] = 'MAIL_FROM_ADDRESS';
    return $missing ? 'Confira no .env: '.implode(', ',$missing).'.' : null;
}

function smtpFailure(Throwable $error): string
{
    if ($setup = smtpSetupProblem()) return $setup;
    $detail = strtolower($error->getMessage());
    return match (true) {
        preg_match('/\b(530|534|535)\b|authenticat/',$detail)===1 => 'O SMTP recusou a autenticação. Confira a conta e a senha de e-mail.',
        preg_match('/certificate|tls|ssl/',$detail)===1 => 'Falha de TLS. Confira o servidor, a porta e MAIL_SCHEME.',
        preg_match('/\b(550|551|553|554)\b/',$detail)===1 => 'O SMTP recusou o remetente ou o destinatário.',
        preg_match('/timed out|connection|network|getaddrinfo/',$detail)===1 => 'Falha de conexão ao SMTP. Confira o servidor e a porta.',
        default => 'O SMTP recusou o envio. Confira a configuração e teste novamente.',
    };
}

function sendAttendanceMail(array $recipients, string $subject, string $body): void
{
    if ($setup = smtpSetupProblem()) throw new DomainException($setup);
    Illuminate\Support\Facades\Mail::mailer('smtp')->raw($body,
        fn($message)=>$message->bcc($recipients)->subject($subject));
}

function sendNotice(PDO $db, int $id): void
{
    $claim = sql($db, "UPDATE closures SET delivery='sending' WHERE id=? AND delivery IN ('pending','failed')", [$id]);
    if ($claim->rowCount() !== 1) return;
    try {
        $call = sql($db, 'SELECT * FROM closures WHERE id=?', [$id])->fetch();
        $counts = sql($db, 'SELECT status,COUNT(*) AS total FROM attendance WHERE closure_id=? GROUP BY status', [$id])->fetchAll();
        $areas = sql($db, 'SELECT DISTINCT area FROM attendance WHERE closure_id=? ORDER BY area', [$id])->fetchAll(PDO::FETCH_COLUMN);
        $subject = 'Chamada fechada | Turno '.$call['shift'].' | '.date('d/m/Y', strtotime($call['call_day']));
        $recipients = json_decode($call['recipients'], true, flags: JSON_THROW_ON_ERROR);
        $body = ['Equipe: '.teamName(teamNames($db),$call['team']), 'Áreas: '.implode(', ', $areas), 'Responsável: '.$call['author_name'],
            'Salvo em: '.attendanceLocalTime($call['saved_at']), ''];
        foreach ($counts as $row) $body[] = STATUSES[$row['status']].': '.$row['total'];
        sendAttendanceMail($recipients,$subject,implode("\n",$body));
        sql($db, "UPDATE closures SET delivery='sent',delivery_error=NULL WHERE id=?", [$id]);
    } catch (Throwable $error) {
        error_log('Falha SMTP na chamada '.$id.' ('.get_class($error).')');
        sql($db, "UPDATE closures SET delivery='failed',delivery_error=? WHERE id=?", [smtpFailure($error),$id]);
    }
}
