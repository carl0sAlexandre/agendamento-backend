<?php

namespace Routes;
use core\ConfigRouter;
use Projeto\Controller\AgendamentoController;
use Projeto\Controller\AtendimentoController;
use Projeto\Controller\AuditoriaController;
use Projeto\Controller\BloqueioController;
use Projeto\Controller\CadastroController;
use Projeto\Controller\DisponibilidadeController;
use Projeto\Controller\EscalaController;
use Projeto\Controller\EstabelecimentoController;
use Projeto\Controller\LoginController;
use Projeto\Controller\MeusAgendamentosController;
use Projeto\Controller\NotificacaoController;
use Projeto\Controller\PerfilController;
use Projeto\Controller\ProfissionalController;
use Projeto\Controller\RelatorioController;
use Projeto\Controller\ServicoController;
use Projeto\Controller\UsuariosController;
use Projeto\middleware\Jwt;

/**
 * 6º parâmetro (perfis): false = qualquer usuário logado; true = só administrador;
 * array = perfis aceitos. 7º parâmetro: permissão exigida do profissional
 * (agenda, confirmar, bloquear, contas, relatorios) — o administrador tem todas.
 */
class Routes extends ConfigRouter
{
   private const CLIENTE = ['cliente'];
   private const PROFISSIONAL = ['prestador'];
   private const ADMIN = true;
   private const EQUIPE = ['prestador', 'administrador'];

   public function __construct()
   {
      // Acesso (públicas)
      $this->addNewRoute("Login","POST",LoginController::class,'login',null,false);
      $this->addNewRoute("Cadastro","POST",CadastroController::class,'cliente',null,false);
      $this->addNewRoute("CadastroNegocio","POST",CadastroController::class,'negocio',null,false);

      // Conta do usuário logado (todos os perfis)
      $this->addNewRoute("Logout","POST",LoginController::class,'logout',Jwt::class,false);
      $this->addNewRoute("Me","GET",LoginController::class,'me',Jwt::class,false);
      $this->addNewRoute("Perfil","PUT",PerfilController::class,'atualizar',Jwt::class,false);
      $this->addNewRoute("Senha","PUT",PerfilController::class,'senha',Jwt::class,false);
      $this->addNewRoute("MeusDados","GET",PerfilController::class,'exportar',Jwt::class,false);
      $this->addNewRoute("MinhaConta","DELETE",PerfilController::class,'excluir',Jwt::class,self::CLIENTE);
      $this->addNewRoute("Foto","POST",PerfilController::class,'foto',Jwt::class,false);
      $this->addNewRoute("Foto","DELETE",PerfilController::class,'removerFoto',Jwt::class,false);
      $this->addNewRoute("Notificacoes","GET",NotificacaoController::class,'index',Jwt::class,false);
      $this->addNewRoute("NotificacoesLidas","PUT",NotificacaoController::class,'lerTodas',Jwt::class,false);
      $this->addNewRoute("Notificacoes/{id}/Lida","PUT",NotificacaoController::class,'lerUma',Jwt::class,false);

      // Busca e disponibilidade (qualquer perfil logado)
      $this->addNewRoute("Estabelecimentos","GET",EstabelecimentoController::class,'index',Jwt::class,false);
      $this->addNewRoute("Estabelecimentos/{id}","GET",EstabelecimentoController::class,'show',Jwt::class,false);
      $this->addNewRoute("Disponibilidade","GET",DisponibilidadeController::class,'horarios',Jwt::class,false);
      $this->addNewRoute("DisponibilidadeDias","GET",DisponibilidadeController::class,'dias',Jwt::class,false);

      // Área do cliente
      $this->addNewRoute("MeusAgendamentos","GET",MeusAgendamentosController::class,'index',Jwt::class,self::CLIENTE);
      $this->addNewRoute("MeusAgendamentos","POST",MeusAgendamentosController::class,'store',Jwt::class,self::CLIENTE);
      $this->addNewRoute("MeusAgendamentos/{id}","GET",MeusAgendamentosController::class,'show',Jwt::class,self::CLIENTE);
      $this->addNewRoute("MeusAgendamentos/{id}/Reagendar","PUT",MeusAgendamentosController::class,'reagendar',Jwt::class,self::CLIENTE);
      $this->addNewRoute("MeusAgendamentos/{id}/Cancelar","PUT",MeusAgendamentosController::class,'cancelar',Jwt::class,self::CLIENTE);

      // Área do profissional
      $this->addNewRoute("Atendimentos","GET",AtendimentoController::class,'index',Jwt::class,self::PROFISSIONAL,'agenda');
      $this->addNewRoute("Atendimentos/{id}","GET",AtendimentoController::class,'show',Jwt::class,self::PROFISSIONAL,'agenda');
      $this->addNewRoute("Atendimentos/{id}/Status","PUT",AtendimentoController::class,'status',Jwt::class,self::PROFISSIONAL,'confirmar');
      $this->addNewRoute("Atendimentos/{id}/Observacoes","PUT",AtendimentoController::class,'observacoes',Jwt::class,self::PROFISSIONAL,'agenda');
      $this->addNewRoute("ResumoAtendimentos","GET",AtendimentoController::class,'resumo',Jwt::class,self::PROFISSIONAL,'agenda');
      $this->addNewRoute("HistoricoClientes","GET",AtendimentoController::class,'clientes',Jwt::class,self::PROFISSIONAL,'agenda');
      $this->addNewRoute("Bloqueios","GET",BloqueioController::class,'index',Jwt::class,self::PROFISSIONAL,'bloquear');
      $this->addNewRoute("Bloqueios","POST",BloqueioController::class,'store',Jwt::class,self::PROFISSIONAL,'bloquear');
      $this->addNewRoute("Bloqueios/{id}","DELETE",BloqueioController::class,'destroy',Jwt::class,self::PROFISSIONAL,'bloquear');
      $this->addNewRoute("MinhaEscala","GET",EscalaController::class,'minha',Jwt::class,self::PROFISSIONAL);
      $this->addNewRoute("MinhaEscala","PUT",EscalaController::class,'definirMinha',Jwt::class,self::PROFISSIONAL);

      // Área do administrador
      $this->addNewRoute("Painel","GET",RelatorioController::class,'painel',Jwt::class,self::ADMIN);
      $this->addNewRoute("Agendamentos","GET",AgendamentoController::class,'index',Jwt::class,self::ADMIN);
      $this->addNewRoute("Agendamentos","POST",AgendamentoController::class,'store',Jwt::class,self::ADMIN);
      $this->addNewRoute("Agendamentos/{id}","GET",AgendamentoController::class,'show',Jwt::class,self::ADMIN);
      $this->addNewRoute("Agendamentos/{id}","PUT",AgendamentoController::class,'update',Jwt::class,self::ADMIN);
      $this->addNewRoute("Agendamentos/{id}/Status","PUT",AgendamentoController::class,'status',Jwt::class,self::ADMIN);
      $this->addNewRoute("Servicos","GET",ServicoController::class,'index',Jwt::class,self::ADMIN);
      $this->addNewRoute("Servicos","POST",ServicoController::class,'store',Jwt::class,self::ADMIN);
      $this->addNewRoute("Servicos/{id}","GET",ServicoController::class,'show',Jwt::class,self::ADMIN);
      $this->addNewRoute("Servicos/{id}","PUT",ServicoController::class,'update',Jwt::class,self::ADMIN);
      $this->addNewRoute("Profissionais","GET",ProfissionalController::class,'index',Jwt::class,self::ADMIN);
      $this->addNewRoute("Profissionais","POST",ProfissionalController::class,'store',Jwt::class,self::ADMIN);
      $this->addNewRoute("Profissionais/{id}","PUT",ProfissionalController::class,'update',Jwt::class,self::ADMIN);
      $this->addNewRoute("Escala","GET",EscalaController::class,'semana',Jwt::class,self::ADMIN);
      $this->addNewRoute("Escala/{id}","PUT",EscalaController::class,'definir',Jwt::class,self::ADMIN);
      $this->addNewRoute("MeuEstabelecimento","GET",EstabelecimentoController::class,'meu',Jwt::class,self::ADMIN);
      $this->addNewRoute("MeuEstabelecimento","PUT",EstabelecimentoController::class,'atualizar',Jwt::class,self::ADMIN);
      $this->addNewRoute("MeuEstabelecimento/Foto","POST",EstabelecimentoController::class,'foto',Jwt::class,self::ADMIN);
      $this->addNewRoute("MeuEstabelecimento/Foto","DELETE",EstabelecimentoController::class,'removerFoto',Jwt::class,self::ADMIN);
      $this->addNewRoute("Permissoes","GET",EstabelecimentoController::class,'permissoesProfissional',Jwt::class,self::ADMIN);
      $this->addNewRoute("Permissoes","PUT",EstabelecimentoController::class,'salvarPermissoesProfissional',Jwt::class,self::ADMIN);
      $this->addNewRoute("Auditoria","GET",AuditoriaController::class,'index',Jwt::class,self::ADMIN);

      // Equipe com permissão concedida pelo administrador
      $this->addNewRoute("Relatorios","GET",RelatorioController::class,'relatorio',Jwt::class,self::EQUIPE,'relatorios');
      $this->addNewRoute("Usuarios","GET",UsuariosController::class,'index',Jwt::class,self::EQUIPE,'contas');
   }
}
