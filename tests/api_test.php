<?php

$base = rtrim($argv[1] ?? 'http://localhost:8097', '/');
$falhas = 0;
$total = 0;

function req(string $metodo, string $rota, $corpo = null, ?string $token = null): array
{
    global $base;
    $ch = curl_init($base . '/' . ltrim($rota, '/'));
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token) {
        $headers[] = "Authorization: Bearer {$token}";
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $corpo !== null ? json_encode($corpo) : null,
    ]);
    $resposta = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$status, json_decode($resposta, true), $resposta];
}

function upload(string $rota, string $caminho, string $mime, ?string $token): array
{
    global $base;
    $ch = curl_init($base . '/' . ltrim($rota, '/'));
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $token ? ["Authorization: Bearer {$token}"] : [],
        CURLOPT_POSTFIELDS => ['foto' => new CURLFile($caminho, $mime, basename($caminho))],
    ]);
    $resposta = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$status, json_decode($resposta, true), $resposta];
}

function baixar(string $caminho): array
{
    global $base;
    $ch = curl_init($base . $caminho);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true]);
    $corpo = curl_exec($ch);
    $info = [curl_getinfo($ch, CURLINFO_HTTP_CODE), curl_getinfo($ch, CURLINFO_CONTENT_TYPE), $corpo];
    curl_close($ch);
    return $info;
}

function ok(bool $condicao, string $descricao, $detalhe = null): void
{
    global $falhas, $total;
    $total++;
    if ($condicao) {
        echo "  OK    {$descricao}\n";
        return;
    }
    $falhas++;
    echo "  FALHA {$descricao}" . ($detalhe !== null ? ' → ' . (is_string($detalhe) ? $detalhe : json_encode($detalhe, JSON_UNESCAPED_UNICODE)) : '') . "\n";
}

function secao(string $titulo): void
{
    echo "\n== {$titulo}\n";
}

$segunda = new DateTimeImmutable('next monday');
if ($segunda < new DateTimeImmutable('+7 days')) {
    $segunda = $segunda->modify('+7 days');
}
$dia = $segunda->format('Y-m-d');
$terca = $segunda->modify('+1 day')->format('Y-m-d');
$sufixo = bin2hex(random_bytes(3));

secao('Cadastro do negócio e do cliente (RF11, RF13)');
[$s, $r] = req('POST', 'CadastroNegocio', [
    'nome' => 'Vitor Souza', 'email' => "vitor.{$sufixo}@teste.com", 'senha' => 'senha-forte-1', 'telefone' => '(64) 99999-0000',
    'consentimento' => true, 'atende' => true, 'especialidade' => 'Cortes clássicos',
    'estabelecimento' => ['nome' => "Barbearia Dom Vitor {$sufixo}", 'categoria' => 'Barbearia', 'cidade' => 'Acreúna — GO',
        'abertura' => '09:00', 'fechamento' => '19:00', 'dias_funcionamento' => [1, 2, 3, 4, 5, 6]],
]);
ok($s === 201 && $r['usuario']['tipo'] === 'administrador', 'cadastrar negócio cria administrador e devolve token', $r);
$admin = $r['token'] ?? null;
$adminId = $r['usuario']['id'] ?? null;
$estabId = $r['usuario']['estabelecimento_id'] ?? null;

[$s, $r] = req('POST', 'Cadastro', ['nome' => 'Ana', 'email' => "ana.{$sufixo}@teste.com", 'senha' => 'senha-forte-2', 'telefone' => '64998124477']);
ok($s === 422, 'cadastro sem aceite do termo é recusado (RF11)', $r);
[$s, $r] = req('POST', 'Cadastro', ['nome' => 'Ana', 'email' => "ana.{$sufixo}@teste.com", 'senha' => '123', 'telefone' => '64998124477', 'consentimento' => true]);
ok($s === 422, 'senha curta é recusada', $r);
[$s, $r] = req('POST', 'Cadastro', ['nome' => 'Ana Beatriz', 'email' => "ana.{$sufixo}@teste.com", 'senha' => 'senha-forte-2', 'telefone' => '64998124477', 'consentimento' => true]);
ok($s === 201 && $r['usuario']['tipo'] === 'cliente', 'cadastro de cliente devolve token', $r);
$ana = $r['token'] ?? null;
$anaId = $r['usuario']['id'] ?? null;
[$s, $r] = req('POST', 'Cadastro', ['nome' => 'Outra', 'email' => "ANA.{$sufixo}@teste.com", 'senha' => 'senha-forte-2', 'telefone' => '1', 'consentimento' => true]);
ok($s === 409, 'e-mail repetido (com maiúsculas) é recusado', $r);
[$s, $r] = req('POST', 'Cadastro', ['nome' => 'Bruno', 'email' => "bruno.{$sufixo}@teste.com", 'senha' => 'senha-forte-3', 'telefone' => '64990001111', 'consentimento' => true]);
$bruno = $r['token'] ?? null;

secao('Equipe e serviços (RF03, RF04)');
[$s, $r] = req('POST', 'Profissionais', ['nome' => 'Marcos Reis', 'email' => "marcos.{$sufixo}@teste.com", 'especialidade' => 'Barba e degradê'], $admin);
ok($s === 201 && strlen($r['senha_temporaria'] ?? '') === 10 && $r['status'] === 'convidado', 'convidar profissional devolve senha temporária', $r);
$marcosId = $r['id'] ?? null;
ok(($r['jornada'] ?? '') === 'Seg a sáb, 09:00–19:00', 'jornada inicial copia o horário do estabelecimento', $r['jornada'] ?? null);
[$s, $r] = req('POST', 'Login', ['email' => "marcos.{$sufixo}@teste.com", 'password' => $r['senha_temporaria'] ?? '']);
ok($s === 200 && $r['usuario']['tipo'] === 'prestador', 'profissional entra com a senha temporária', $r);
$marcos = $r['token'] ?? null;
[$s, $r] = req('GET', 'Profissionais', null, $admin);
$statusMarcos = array_column($r ?? [], 'status', 'id')[$marcosId] ?? null;
ok($s === 200 && count($r) === 2 && $statusMarcos === 'ativo', 'convite deixa de ficar pendente após o primeiro login', $r);

[$s, $r] = req('POST', 'Servicos', ['nome' => 'Corte + barba', 'duracao_estimada' => 70, 'preco' => 75, 'profissionais' => [$adminId, $marcosId]], $admin);
ok($s === 201 && $r['profissionais'] === [$adminId, $marcosId], 'cadastrar serviço com dois profissionais', $r);
$corteBarba = $r['id'] ?? null;
[$s, $r] = req('POST', 'Servicos', ['nome' => 'Corte social', 'duracao_estimada' => 40, 'preco' => 45.5, 'profissionais' => [$adminId]], $admin);
$corteSocial = $r['id'] ?? null;
[$s, $r] = req('POST', 'Servicos', ['nome' => 'X', 'duracao_estimada' => 30, 'preco' => 10, 'profissionais' => [999999]], $admin);
ok($s === 422, 'serviço com profissional de fora da equipe é recusado', $r);
[$s, $r] = req('PUT', "Servicos/{$corteSocial}", ['preco' => 50], $admin);
ok($s === 200 && $r['preco'] === 50.0 && $r['nome'] === 'Corte social', 'editar serviço altera só o enviado', $r);

secao('Permissões por perfil');
[$s] = req('GET', 'Servicos');
ok($s === 401, 'sem token → 401');
[$s] = req('GET', 'Servicos', null, $ana);
ok($s === 403, 'cliente não acessa serviços do administrador → 403');
[$s] = req('GET', 'Painel', null, $marcos);
ok($s === 403, 'profissional não acessa o painel do administrador → 403');
[$s] = req('GET', 'MeusAgendamentos', null, $admin);
ok($s === 403, 'administrador não usa a área do cliente → 403');
[$s] = req('GET', 'Relatorios', null, $marcos);
ok($s === 403, 'profissional sem a permissão "relatorios" → 403');
[$s, $r] = req('PUT', 'Permissoes', ['permissoes' => ['agenda', 'confirmar', 'bloquear', 'relatorios']], $admin);
ok($s === 200, 'administrador concede permissão de relatórios', $r);
[$s] = req('GET', 'Relatorios', null, $marcos);
ok($s === 200, 'profissional passa a ver relatórios na hora (sem novo login)');
[$s] = req('PUT', 'Permissoes', ['permissoes' => ['agenda', 'bloquear']], $admin);
[$s, $r] = req('PUT', 'Atendimentos/1/Status', ['status' => 'concluido'], $marcos);
ok($s === 403, 'profissional sem "confirmar" não muda status', $r);
req('PUT', 'Permissoes', ['permissoes' => ['agenda', 'confirmar', 'bloquear']], $admin);
[$s] = req('GET', 'Rota/Que/Nao/Existe', null, $admin);
ok($s === 404, 'rota inexistente → 404');

secao('Busca e disponibilidade (RF01, RF06)');
[$s, $r] = req('GET', "Estabelecimentos?busca=dom%20vitor%20{$sufixo}", null, $ana);
ok($s === 200 && count($r) >= 1 && $r[0]['funcionamento'] === 'Seg a sáb, 09:00–19:00', 'cliente encontra o estabelecimento pela busca', $r);
[$s, $r] = req('GET', 'Estabelecimentos?busca=acreuna', null, $ana);
ok($s === 200 && count($r) >= 1, 'busca ignora acentos ("acreuna" encontra "Acreúna")', $r);
[$s, $r] = req('GET', "Estabelecimentos/{$estabId}", null, $ana);
ok($s === 200 && count($r['servicos']) === 2 && count($r['profissionais']) === 2 && !isset($r['permissoes_profissional']), 'detalhe mostra serviços e equipe sem dados internos', $r);
[$s, $r] = req('GET', "Disponibilidade?servico_id={$corteSocial}&data={$dia}&prestador_id={$adminId}", null, $ana);
ok($s === 200 && ($r[0]['horario_inicio'] ?? null) === '09:00' && ($r[0]['horario_fim'] ?? null) === '09:40', 'horários livres começam na jornada e somam a duração', $r[0] ?? $r);
ok(end($r)['horario_fim'] <= '19:00', 'último horário termina dentro da jornada', end($r));
[$s, $r] = req('GET', "Disponibilidade?servico_id={$corteBarba}&data={$dia}", null, $ana);
ok($s === 200 && count($r[0]['prestadores'] ?? []) === 2, '"sem preferência" lista os dois profissionais no mesmo horário', $r[0] ?? $r);
[$s, $r] = req('GET', "Disponibilidade?servico_id={$corteSocial}&data={$dia}&prestador_id={$marcosId}", null, $ana);
ok($s === 422, 'profissional que não faz o serviço → 422', $r);
[$s, $r] = req('GET', "Disponibilidade?servico_id={$corteSocial}&data=" . (new DateTimeImmutable('-1 day'))->format('Y-m-d'), null, $ana);
ok($s === 200 && $r === [], 'data passada não tem horários');
[$s, $r] = req('GET', "DisponibilidadeDias?servico_id={$corteSocial}&dias=14", null, $ana);
ok($s === 200 && count($r) >= 10 && !in_array((new DateTimeImmutable('next sunday'))->format('Y-m-d'), array_column($r, 'data'), true), 'dias disponíveis excluem domingo (sem jornada)', $r);

secao('Agendamento e double booking (RF02, RF10)');
[$s, $r] = req('POST', 'MeusAgendamentos', ['servico_id' => $corteSocial, 'prestador_id' => $adminId, 'data' => $dia, 'horario_inicio' => '10:00'], $ana);
ok($s === 201 && $r['status'] === 'confirmado' && $r['horario_fim'] === '10:40' && $r['valor'] === 50.0, 'cliente agenda e o valor do serviço é congelado', $r);
$ag1 = $r['id'] ?? null;
[$s, $r] = req('POST', 'MeusAgendamentos', ['servico_id' => $corteSocial, 'prestador_id' => $adminId, 'data' => $dia, 'horario_inicio' => '10:00'], $bruno);
ok($s === 409 && !empty($r['conflito']), 'mesmo horário por outro cliente → 409 conflito', $r);
[$s, $r] = req('POST', 'MeusAgendamentos', ['servico_id' => $corteSocial, 'prestador_id' => $adminId, 'data' => $dia, 'horario_inicio' => '10:20'], $bruno);
ok($s === 409, 'sobreposição parcial (10:20) → 409', $r);
[$s, $r] = req('POST', 'MeusAgendamentos', ['servico_id' => $corteSocial, 'prestador_id' => $adminId, 'data' => $dia, 'horario_inicio' => '10:40'], $bruno);
ok($s === 201, 'horário encostado (10:40) é permitido', $r);
[$s, $r] = req('POST', 'MeusAgendamentos', ['servico_id' => $corteSocial, 'prestador_id' => $adminId, 'data' => $dia, 'horario_inicio' => '18:40'], $bruno);
ok($s === 422, 'horário que passaria do fim da jornada → 422', $r);
$ontem = (new DateTimeImmutable('yesterday'))->format('Y-m-d');
[$s, $r] = req('POST', 'MeusAgendamentos', ['servico_id' => $corteSocial, 'prestador_id' => $adminId, 'data' => $ontem, 'horario_inicio' => '10:00'], $bruno);
ok($s === 422, 'agendar em data que já passou → 422', $r);
[$s, $r] = req('POST', 'MeusAgendamentos', ['servico_id' => $corteSocial, 'prestador_id' => $adminId, 'data' => (new DateTimeImmutable('+120 days'))->format('Y-m-d'), 'horario_inicio' => '10:00'], $bruno);
ok($s === 422, 'agendar além de 90 dias → 422', $r);
[$s, $r] = req('POST', 'MeusAgendamentos', ['servico_id' => $corteSocial, 'prestador_id' => $adminId, 'data' => '2026-02-30', 'horario_inicio' => '10:00'], $bruno);
ok($s === 422, 'data inexistente (30/02) → 422', $r);
[$s, $r] = req('POST', 'MeusAgendamentos', ['servico_id' => $corteSocial, 'prestador_id' => $adminId, 'data' => $dia, 'horario_inicio' => '25:00'], $bruno);
ok($s === 422, 'horário inválido (25:00) → 422', $r);
[$s, $r] = req('GET', "Disponibilidade?servico_id={$corteSocial}&data={$dia}&prestador_id={$adminId}", null, $ana);
ok(!in_array('10:00', array_column($r, 'horario_inicio'), true), 'horário ocupado some da disponibilidade');
[$s, $r] = req('POST', 'MeusAgendamentos', ['servico_id' => $corteBarba, 'prestador_id' => 'sem-preferencia', 'data' => $dia, 'horario_inicio' => '10:00'], $bruno);
ok($s === 201 && $r['prestador_id'] === $marcosId, '"sem preferência" escolhe quem está livre (Marcos)', $r);

$mh = curl_multi_init();
$handles = [];
foreach (range(1, 6) as $i) {
    $tok = $i % 2 ? $ana : $bruno;
    $ch = curl_init("{$base}/MeusAgendamentos");
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Authorization: Bearer {$tok}"],
        CURLOPT_POSTFIELDS => json_encode(['servico_id' => $corteSocial, 'prestador_id' => $adminId, 'data' => $terca, 'horario_inicio' => '15:00'])]);
    curl_multi_add_handle($mh, $ch);
    $handles[] = $ch;
}
do {
    curl_multi_exec($mh, $rodando);
    curl_multi_select($mh);
} while ($rodando);
$codigos = array_map(fn($ch) => curl_getinfo($ch, CURLINFO_HTTP_CODE), $handles);
$contagem = array_count_values($codigos);
ok(($contagem[201] ?? 0) === 1 && ($contagem[409] ?? 0) === 5, '6 reservas simultâneas do mesmo horário: 1 aceita, 5 recusadas', $codigos);

secao('Bloqueios (RF08)');
[$s, $r] = req('POST', 'Bloqueios', ['tipo' => 'intervalo', 'data_inicio' => $dia, 'data_fim' => $dia, 'hora_inicio' => '12:00', 'hora_fim' => '13:00', 'motivo' => 'Almoço'], $marcos);
ok($s === 201 && $r['tipo'] === 'intervalo' && $r['agendamentos_afetados'] === 0, 'profissional bloqueia intervalo', $r);
$bloqueioId = $r['id'] ?? null;
[$s, $r] = req('GET', "Disponibilidade?servico_id={$corteBarba}&data={$dia}&prestador_id={$marcosId}", null, $ana);
$naHoraDoAlmoco = array_filter($r, fn($x) => $x['horario_inicio'] < '13:00' && $x['horario_fim'] > '12:00');
ok($s === 200 && !$naHoraDoAlmoco, 'horários que tocam o bloqueio somem da disponibilidade');
[$s, $r] = req('POST', 'Bloqueios', ['tipo' => 'dia', 'data_inicio' => $dia], $marcos);
ok($s === 201 && $r['agendamentos_afetados'] === 1, 'bloqueio de dia inteiro informa o agendamento já existente', $r);
req('DELETE', "Bloqueios/{$r['id']}", null, $marcos);
[$s, $r] = req('DELETE', "Bloqueios/{$bloqueioId}", null, $admin);
ok($s === 404, 'dono que atende não apaga o bloqueio de outro profissional', $r);
$hojeIso = (new DateTimeImmutable('today'))->format('Y-m-d');
[$s, $r] = req('POST', 'Bloqueios', ['tipo' => 'dia', 'data_inicio' => (new DateTimeImmutable('yesterday'))->format('Y-m-d'), 'data_fim' => $dia], $marcos);
ok($s === 422, 'bloqueio começando em data que já passou → 422', $r);
[$s, $r] = req('POST', 'Bloqueios', ['tipo' => 'dia', 'data_inicio' => $dia, 'data_fim' => (new DateTimeImmutable('-1 day ' . $dia))->format('Y-m-d')], $marcos);
ok($s === 422, 'bloqueio com data final antes da inicial → 422', $r);
[$s, $r] = req('POST', 'Bloqueios', ['tipo' => 'dia', 'data_inicio' => $dia, 'data_fim' => (new DateTimeImmutable('+400 days'))->format('Y-m-d')], $marcos);
ok($s === 422, 'bloqueio além de 365 dias → 422', $r);
[$s, $r] = req('POST', 'Bloqueios', ['tipo' => 'intervalo', 'data_inicio' => $hojeIso, 'hora_inicio' => '00:00', 'hora_fim' => '00:01'], $marcos);
ok($s === 422, 'intervalo de hoje que já passou → 422', $r);
[$s, $r] = req('POST', 'Bloqueios', ['tipo' => 'intervalo', 'data_inicio' => $dia, 'hora_inicio' => '14:00', 'hora_fim' => '13:00'], $marcos);
ok($s === 422, 'intervalo com fim antes do início → 422', $r);
[$s, $r] = req('POST', 'Bloqueios', ['tipo' => 'dia', 'data_inicio' => '2027-13-01'], $marcos);
ok($s === 422, 'data inválida no bloqueio → 422', $r);
[$s, $r] = req('POST', 'Bloqueios', ['tipo' => 'dia', 'data_inicio' => $dia, 'motivo' => 'Compromisso'], $admin);
ok($s === 201 && $r['prestador_id'] === $adminId, 'dono que atende bloqueia a própria agenda', $r);
[$s] = req('DELETE', "Bloqueios/{$r['id']}", null, $admin);
ok($s === 200, 'dono que atende remove o próprio bloqueio');
[$s, $r] = req('GET', 'Bloqueios', null, $marcos);
ok($s === 200 && count($r) === 1, 'listar bloqueios futuros', $r);

secao('Reagendar e cancelar (RF07)');
[$s, $r] = req('PUT', "MeusAgendamentos/{$ag1}/Reagendar", ['data' => $dia, 'horario_inicio' => '11:30'], $ana);
ok($s === 200 && $r['horario_inicio'] === '11:30' && $r['horario_fim'] === '12:10', 'cliente reagenda o próprio horário', $r);
[$s, $r] = req('PUT', "MeusAgendamentos/{$ag1}/Cancelar", [], $bruno);
ok($s === 404, 'cliente não mexe no agendamento de outro', $r);
[$s, $r] = req('GET', 'Notificacoes', null, $ana);
ok($s === 200 && $r[0]['tipo'] === 'alterado' && $r[1]['tipo'] === 'confirmado', 'notificações de confirmação e alteração (RF05)', $r);
[$s, $r] = req('PUT', "MeusAgendamentos/{$ag1}/Cancelar", [], $ana);
ok($s === 200 && $r['status'] === 'cancelado', 'cliente cancela', $r);
[$s, $r] = req('PUT', "MeusAgendamentos/{$ag1}/Cancelar", [], $ana);
ok($s === 422, 'cancelar de novo é recusado', $r);
[$s, $r] = req('POST', 'MeusAgendamentos', ['servico_id' => $corteSocial, 'prestador_id' => $adminId, 'data' => $dia, 'horario_inicio' => '11:30'], $bruno);
ok($s === 201, 'horário cancelado volta a ficar livre', $r);
[$s, $r] = req('PUT', 'NotificacoesLidas', [], $ana);
[$s, $r] = req('GET', 'Notificacoes?filtro=nao-lidas', null, $ana);
ok($s === 200 && $r === [], 'marcar todas como lidas');

[$s, $r] = req('PUT', 'MeuEstabelecimento', ['antecedencia_reserva_min' => 0, 'dias_funcionamento' => [0, 1, 2, 3, 4, 5, 6], 'abertura' => '00:00', 'fechamento' => '23:59'], $admin);
ok($s === 200 && $r['antecedencia_reserva_min'] === 0, 'administrador altera regras de agendamento', $r);
$agora = new DateTimeImmutable();
$daquiAPouco = $agora->modify('+40 minutes');
if ($daquiAPouco->format('Y-m-d') === $agora->format('Y-m-d') && $daquiAPouco->format('H:i') < '23:00') {
    $jornadaHoje = ['dia_semana' => (int) $agora->format('w'), 'hora_inicio' => '00:00', 'hora_fim' => '23:59'];
    req('PUT', "Escala/{$adminId}", ['jornadas' => [$jornadaHoje]], $admin);
    $slots = req('GET', "Disponibilidade?servico_id={$corteSocial}&data={$agora->format('Y-m-d')}&prestador_id={$adminId}", null, $ana)[1];
    [$s, $r] = req('POST', 'MeusAgendamentos', ['servico_id' => $corteSocial, 'prestador_id' => $adminId, 'data' => $agora->format('Y-m-d'), 'horario_inicio' => $slots[0]['horario_inicio']], $ana);
    ok($s === 201 && $r['pode_alterar'] === false, 'agendamento para daqui a pouco nasce sem poder ser alterado', $r);
    [$s, $r2] = req('PUT', "MeusAgendamentos/{$r['id']}/Cancelar", [], $ana);
    ok($s === 422, 'cancelar com menos de 2h de antecedência é recusado', $r2);
    [$s, $r2] = req('PUT', "Agendamentos/{$r['id']}/Status", ['status' => 'cancelado'], $admin);
    ok($s === 200, 'administrador pode cancelar fora do prazo', $r2);
} else {
    echo "  (pulado: teste de prazo precisa rodar antes das 22h)\n";
}
$semanaPadrao = array_map(fn($d) => ['dia_semana' => $d, 'hora_inicio' => '09:00', 'hora_fim' => '19:00'], [1, 2, 3, 4, 5, 6]);
req('PUT', 'MeuEstabelecimento', ['dias_funcionamento' => [1, 2, 3, 4, 5, 6], 'abertura' => '09:00', 'fechamento' => '19:00'], $admin);
req('PUT', "Escala/{$adminId}", ['jornadas' => $semanaPadrao], $admin);
[$s, $r] = req('PUT', "Escala/{$adminId}", ['jornadas' => [['dia_semana' => 1, 'hora_inicio' => '09:00', 'hora_fim' => '12:00'], ['dia_semana' => 1, 'hora_inicio' => '11:00', 'hora_fim' => '14:00']]], $admin);
ok($s === 422, 'jornadas sobrepostas no mesmo dia são recusadas', $r);
[$s, $r] = req('PUT', 'MinhaEscala', ['jornadas' => [['dia_semana' => 0, 'hora_inicio' => '09:00', 'hora_fim' => '12:00']]], $marcos);
ok($s === 422 && str_contains($r['message'] ?? '', 'não abre domingo'), 'jornada em dia que o estabelecimento não abre é recusada', $r);
[$s, $r] = req('PUT', 'MinhaEscala', ['jornadas' => [['dia_semana' => 1, 'hora_inicio' => '08:00', 'hora_fim' => '12:00']]], $marcos);
ok($s === 422 && str_contains($r['message'] ?? '', '09:00–19:00'), 'jornada antes da abertura é recusada', $r);
[$s, $r] = req('PUT', 'MinhaEscala', ['jornadas' => [['dia_semana' => 3, 'hora_inicio' => '13:00', 'hora_fim' => '18:00']]], $admin);
ok($s === 200 && count($r) === 1 && $r[0]['prestador_id'] === $adminId, 'dono que atende altera a própria jornada', $r);
[$s, $r] = req('GET', 'MinhaEscala', null, $admin);
ok($s === 200 && count($r) === 1 && $r[0]['hora_inicio'] === '13:00', 'dono que atende consulta a própria jornada', $r);
[$s, $r] = req('PUT', 'MinhaEscala', ['jornadas' => [['dia_semana' => 0, 'hora_inicio' => '09:00', 'hora_fim' => '12:00']]], $admin);
ok($s === 422, 'jornada do dono também respeita o funcionamento', $r);
[$s, $r] = req('GET', 'MinhaEscala', null, $ana);
ok($s === 403, 'cliente não acessa jornada', $r);
req('PUT', "Escala/{$adminId}", ['jornadas' => $semanaPadrao], $admin);
[$s, $r] = req('PUT', "Escala/{$marcosId}", ['jornadas' => [['dia_semana' => 2, 'hora_inicio' => '15:00', 'hora_fim' => '20:00']]], $admin);
ok($s === 422, 'administrador também não define jornada depois do fechamento', $r);
[$s, $r] = req('PUT', 'MeuEstabelecimento', ['dias_funcionamento' => [1, 2, 3, 4, 5], 'abertura' => '10:00', 'fechamento' => '18:00'], $admin);
ok($s === 200 && $r['jornadas_ajustadas'] === 2, 'reduzir o funcionamento ajusta as jornadas da equipe', $r['jornadas_ajustadas'] ?? $r);
[$s, $r] = req('GET', 'MinhaEscala', null, $marcos);
ok($s === 200 && count($r) === 5 && $r[0]['hora_inicio'] === '10:00' && $r[0]['hora_fim'] === '18:00', 'jornada cortada para 10:00–18:00 e sábado removido', $r);
req('PUT', 'MeuEstabelecimento', ['dias_funcionamento' => [1, 2, 3, 4, 5, 6], 'abertura' => '09:00', 'fechamento' => '19:00'], $admin);
req('PUT', "Escala/{$adminId}", ['jornadas' => $semanaPadrao], $admin);
req('PUT', "Escala/{$marcosId}", ['jornadas' => $semanaPadrao], $admin);

secao('Área do profissional e observações (RF12, LGPD)');
[$s, $r] = req('GET', "Atendimentos?data={$dia}", null, $marcos);
ok($s === 200 && count($r) === 1 && $r[0]['cliente'] === 'Bruno', 'profissional vê só a própria agenda', $r);
$atMarcos = $r[0]['id'] ?? null;
[$s, $r] = req('GET', "Atendimentos/{$ag1}", null, $marcos);
ok($s === 404, 'profissional não abre atendimento de outro profissional', $r);
[$s, $r] = req('PUT', "Atendimentos/{$atMarcos}/Status", ['status' => 'concluido'], $marcos);
ok($s === 422, 'não conclui atendimento que ainda não começou', $r);
[$s, $r] = req('PUT', "Atendimentos/{$atMarcos}/Status", ['status' => 'confirmado', 'presenca' => true], $marcos);
ok($s === 200 && $r['presenca_confirmada'] === true, 'confirmar presença', $r);
[$s, $r] = req('PUT', "Atendimentos/{$atMarcos}/Observacoes", ['observacoes' => 'Alergia a lâmina descartável', 'base_legal' => true], $marcos);
ok($s === 422, 'observação exige consentimento específico do cliente', $r);
[$s, $r] = req('PUT', 'Perfil', ['consentimento_observacoes' => true], $bruno);
ok($s === 200 && $r['consentimento_observacoes_em'] !== null, 'cliente autoriza observações no perfil (com data e hora)', $r);
[$s, $r] = req('PUT', "Atendimentos/{$atMarcos}/Observacoes", ['observacoes' => 'Alergia a lâmina descartável'], $marcos);
ok($s === 422, 'observação exige a confirmação de base legal', $r);
[$s, $r] = req('PUT', "Atendimentos/{$atMarcos}/Observacoes", ['observacoes' => 'Alergia a lâmina descartável', 'base_legal' => true], $marcos);
ok($s === 200 && $r['observacoes'] === 'Alergia a lâmina descartável', 'profissional registra observação', $r);
[$s, $r] = req('GET', "MeusAgendamentos/{$atMarcos}", null, $bruno);
ok($s === 200 && !array_key_exists('observacoes', $r), 'cliente não vê observações técnicas na agenda', $r);
[$s, $r] = req('GET', "Agendamentos/{$atMarcos}", null, $admin);
ok($s === 200 && $r['observacoes'] === 'Alergia a lâmina descartável', 'administrador vê as observações', $r);
[$s, $r] = req('GET', 'HistoricoClientes?busca=brun', null, $marcos);
ok($s === 200 && count($r) === 1 && $r[0]['possui_observacoes'] === true, 'histórico de clientes com busca', $r);
[$s, $r] = req('GET', 'MinhaEscala', null, $marcos);
ok($s === 200 && count($r) === 6, 'profissional consulta a própria escala', $r);

secao('Área do administrador (RF09, RF14)');
[$s, $r] = req('POST', 'Agendamentos', ['cliente_nome' => 'Diego Martins', 'cliente_telefone' => '64991002030', 'servico_id' => $corteBarba, 'prestador_id' => $marcosId, 'data' => $terca, 'horario_inicio' => '09:00'], $admin);
ok($s === 201 && $r['cliente'] === 'Diego Martins' && $r['cliente_id'] === null, 'agendamento de balcão (cliente sem conta)', $r);
$balcao = $r['id'] ?? null;
[$s, $r] = req('PUT', "Agendamentos/{$balcao}", ['data' => $terca, 'horario_inicio' => '16:00', 'prestador_id' => $adminId], $admin);
ok($s === 200 && $r['profissional'] === 'Vitor Souza' && $r['horario_inicio'] === '16:00', 'administrador troca profissional e horário', $r);
[$s, $r] = req('GET', "Agendamentos?busca=diego", null, $admin);
ok($s === 200 && count($r) === 1, 'busca de agendamentos por cliente', $r);
[$s, $r] = req('GET', "Painel?data={$dia}", null, $admin);
ok($s === 200 && $r['indicadores']['agendamentos'] === 3 && count($r['produtividade']) === 2, 'painel do dia com indicadores e produtividade', $r['indicadores'] ?? $r);
[$s, $r] = req('GET', "Relatorios?de={$dia}&ate={$terca}", null, $admin);
ok($s === 200 && $r['indicadores']['atendimentos']['valor'] === 5 && $r['mais_procurados'][0]['servico'] === 'Corte social', 'relatório do período', $r['indicadores'] ?? $r);
[$s, $r] = req('GET', "Escala?semana={$dia}", null, $admin);
ok($s === 200 && $r['semana_inicio'] === $dia && count($r['linhas']) === 2 && $r['conflitos'] === 0, 'escala da semana sem conflitos', $r['conflitos'] ?? $r);
[$s, $r] = req('GET', 'Usuarios', null, $admin);
ok($s === 200 && count($r) === 4 && $r[0]['perfil'] === 'Administrador', 'usuários do estabelecimento (admin, equipe e clientes)', $r);
[$s, $r] = req('GET', 'Auditoria?periodo=hoje', null, $admin);
$categorias = array_unique(array_map(fn($l) => explode(' • ', $l['categoria'])[0], $r ?? []));
ok($s === 200 && in_array('Autenticação', $categorias, true) && in_array('Agenda', $categorias, true) && in_array('Dados sensíveis', $categorias, true), 'auditoria registra login, agenda e dados sensíveis', $categorias);
[$s, $r] = req('GET', 'Auditoria?periodo=hoje&categoria=' . rawurlencode('Usuários'), null, $admin);
ok($s === 200 && count($r) >= 2, 'auditoria filtra por categoria', $r);

secao('Fotos de usuários e estabelecimentos');
$tmp = sys_get_temp_dir() . '/api_test_' . $sufixo;
@mkdir($tmp);
$img = imagecreatetruecolor(1600, 1200);
imagefill($img, 0, 0, imagecolorallocate($img, 14, 77, 90));
imagejpeg($img, "{$tmp}/foto.jpg", 90);
imagepng(imagecreatetruecolor(300, 300), "{$tmp}/outra.png");
file_put_contents("{$tmp}/falsa.png", "<?php echo 'não sou imagem'; ?>");
file_put_contents("{$tmp}/grande.jpg", random_bytes(2_600_000));

[$s, $r] = upload('Foto', "{$tmp}/foto.jpg", 'image/jpeg', $ana);
ok($s === 200 && preg_match('#^/uploads/usuarios/[a-f0-9]{32}\.webp$#', $r['foto'] ?? ''), 'cliente envia foto de perfil (nome aleatório, .webp)', $r);
$anaFoto = $r['foto'] ?? '';
[$s, $tipo, $corpo] = baixar($anaFoto);
$dim = @getimagesizefromstring($corpo);
ok($s === 200 && str_starts_with((string) $tipo, 'image/webp') && $dim[0] === 800 && $dim[1] === 600, 'foto é servida em WebP e reduzida para 800×600', [$s, $tipo, $dim]);
[$s, $r] = upload('Foto', "{$tmp}/falsa.png", 'image/png', $ana);
ok($s === 422, 'arquivo que não é imagem (com extensão .png) é recusado', $r);
[$s, $r] = upload('Foto', "{$tmp}/grande.jpg", 'image/jpeg', $ana);
ok($s === 422, 'arquivo acima de 2 MB é recusado', $r);
[$s, $r] = upload('Foto', "{$tmp}/foto.jpg", 'image/jpeg', null);
ok($s === 401, 'upload sem token → 401');
[$s, $r] = upload('Foto', "{$tmp}/outra.png", 'image/png', $marcos);
ok($s === 200, 'profissional envia foto', $r);
$fotoAntiga = $r['foto'] ?? '';
[$s, $r] = upload('Foto', "{$tmp}/foto.jpg", 'image/jpeg', $marcos);
ok($s === 200 && $r['foto'] !== $fotoAntiga && baixar($fotoAntiga)[0] === 404, 'trocar a foto apaga o arquivo anterior', $r);
[$s, $r] = upload('MeuEstabelecimento/Foto', "{$tmp}/foto.jpg", 'image/jpeg', $ana);
ok($s === 403, 'cliente não altera foto de estabelecimento');
[$s, $r] = upload('MeuEstabelecimento/Foto', "{$tmp}/foto.jpg", 'image/jpeg', $admin);
ok($s === 200 && str_starts_with($r['foto'] ?? '', '/uploads/estabelecimentos/'), 'administrador envia foto do estabelecimento', $r);
$fotoEstab = $r['foto'] ?? '';
[$s, $r] = req('GET', "Estabelecimentos?busca=dom%20vitor%20{$sufixo}", null, $bruno);
ok($s === 200 && ($r[0]['foto'] ?? null) === $fotoEstab, 'foto do estabelecimento aparece na busca do cliente', $r[0] ?? $r);
[$s, $r] = req('GET', "Estabelecimentos/{$estabId}", null, $bruno);
$fotosEquipe = array_column($r['profissionais'] ?? [], 'foto', 'id');
ok($s === 200 && !empty($fotosEquipe[$marcosId]), 'foto do profissional aparece na escolha do agendamento', $fotosEquipe);
[$s, $r] = req('DELETE', 'MeuEstabelecimento/Foto', [], $admin);
ok($s === 200 && $r['foto'] === null && baixar($fotoEstab)[0] === 404, 'remover foto do estabelecimento apaga o arquivo', $r);
array_map('unlink', glob("{$tmp}/*"));
rmdir($tmp);

secao('Conta e sessão (RNF09, LGPD art. 18)');
[$s, $r] = req('POST', 'RecuperarSenha', ['email' => "bruno.{$sufixo}@teste.com"]);
[$s2, $r2] = req('POST', 'RecuperarSenha', ['email' => "ninguem.{$sufixo}@teste.com"]);
ok($s === 200 && $s2 === 200 && $r['message'] === $r2['message'], 'recuperar senha responde igual para e-mail cadastrado ou não', [$r, $r2]);
[$s, $r] = req('POST', 'RedefinirSenha', ['token' => str_repeat('a', 64), 'nova_senha' => 'qualquer-senha-1']);
ok($s === 422, 'link de recuperação falso é recusado', $r);
[$s, $r] = req('PUT', 'Senha', ['senha_atual' => 'errada', 'nova_senha' => 'nova-senha-123'], $bruno);
ok($s === 422, 'trocar senha exige a senha atual', $r);
[$s, $r] = req('POST', 'Login', ['email' => "bruno.{$sufixo}@teste.com", 'password' => 'senha-forte-3']);
$brunoOutraSessao = $r['token'] ?? null;
[$s, $r] = req('PUT', 'Senha', ['senha_atual' => 'senha-forte-3', 'nova_senha' => 'nova-senha-123'], $bruno);
ok($s === 200, 'trocar senha', $r);
[$s] = req('GET', 'Me', null, $brunoOutraSessao);
ok($s === 401, 'trocar a senha encerra as outras sessões');
[$s] = req('GET', 'Me', null, $bruno);
ok($s === 200, 'a sessão atual continua válida');
[$s, $r] = req('GET', 'MeusDados', null, $bruno);
ok($s === 200 && count($r['agendamentos']) >= 3, 'exportar os próprios dados', $r);
[$s, $r] = req('PUT', "Profissionais/{$marcosId}", ['ativo' => false], $admin);
ok($s === 200 && $r['status'] === 'inativo', 'administrador desativa profissional', $r);
[$s] = req('GET', 'Me', null, $marcos);
ok($s === 401, 'profissional desativado perde o acesso na hora');
[$s, $r] = req('PUT', "Profissionais/{$adminId}", ['ativo' => false], $admin);
ok($s === 422, 'administrador não desativa a si mesmo', $r);
[$s, $r] = req('DELETE', 'MinhaConta', ['senha' => 'senha-forte-2'], $ana);
ok($s === 200, 'cliente exclui a conta', $r);
[$s] = req('POST', 'Login', ['email' => "ana.{$sufixo}@teste.com", 'password' => 'senha-forte-2']);
ok($s === 406, 'conta excluída não entra mais');
ok(baixar($anaFoto)[0] === 404, 'excluir a conta apaga a foto do cliente (LGPD)');
[$s, $r] = req('POST', 'Logout', [], $admin);
ok($s === 200, 'logout');
[$s] = req('GET', 'Me', null, $admin);
ok($s === 401, 'token não vale depois do logout');

echo "\n{$total} verificações, {$falhas} falha(s)\n";
exit($falhas ? 1 : 0);
