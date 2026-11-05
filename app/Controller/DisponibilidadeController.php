<?php
namespace Projeto\Controller;
use core\http\Response;
use core\Validacao;
use Projeto\middleware\Jwt;
use Projeto\Model\DisponibilidadeModel;

class DisponibilidadeController extends DisponibilidadeModel
{
    public function horarios($query)
    {
        try {
            Validacao::obrigatorios($query, ['servico_id' => 'Serviço', 'data' => 'Data']);
            return $this->horariosLivres(
                Validacao::inteiro($query['servico_id'], 'Serviço', 1),
                $query['data'],
                $this->prestador($query),
                !empty($query['ignorar']) ? Validacao::inteiro($query['ignorar'], 'Agendamento', 1) : null,
                Jwt::tipo() === 'cliente'
            );
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    public function dias($query)
    {
        try {
            Validacao::obrigatorios($query, ['servico_id' => 'Serviço']);
            return $this->diasDisponiveis(
                Validacao::inteiro($query['servico_id'], 'Serviço', 1),
                $this->prestador($query),
                (int) ($query['dias'] ?? 14)
            );
        } catch (\Throwable $th) {
            return Response::erro($th);
        }
    }

    private function prestador($query): ?int
    {
        return !empty($query['prestador_id']) && $query['prestador_id'] !== 'sem-preferencia'
            ? Validacao::inteiro($query['prestador_id'], 'Profissional', 1)
            : null;
    }
}
