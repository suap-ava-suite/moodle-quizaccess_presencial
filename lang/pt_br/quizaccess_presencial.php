<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Strings de idioma da regra de acesso Liberação Presencial.
 *
 * @package    quizaccess_presencial
 * @copyright  2026 SUAP AVA Suite
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['addapplicators'] = 'Incluir contas selecionadas';
$string['addapplicatorsheading'] = 'Adicionar aplicadores';
$string['addapplicatorsheading_help'] = 'Selecione contas elegíveis para conceder imediatamente uma Delegação de aplicação, sem convite, matrícula ou atribuição de papel.';
$string['applicationaccessdenied'] = 'Você não possui acesso a esta aplicação no momento.';
$string['applicationnoclosing'] = 'Sem fechamento';
$string['applicationnoopening'] = 'Sem abertura';
$string['applicationnotstarted'] = 'O Período de disponibilidade do Questionário ainda não começou. Dados de estudantes e ações operacionais estão indisponíveis.';
$string['applicationpanel'] = 'Painel do Aplicador';
$string['applicationperiod'] = 'Período de disponibilidade do Questionário: {$a->start} – {$a->end}';
$string['applicationstate'] = 'Estado da Delegação';
$string['applicationstate_current'] = 'Atual';
$string['applicationstate_future'] = 'Futura';
$string['applicationstate_help'] = 'Indica sua forma de acesso à aplicação do Questionário:

* Atual: você possui uma Delegação de aplicação vigente e o Período de disponibilidade do Questionário já começou ou a Fila operacional contém Solicitações dentro da Disponibilidade efetiva do estudante.
* Futura: você possui uma Delegação de aplicação, mas o Período de disponibilidade do Questionário ainda não começou e a Fila operacional está vazia.
* Gestão direta do Questionário: seu acesso decorre da permissão para administrar o Questionário, sem depender de uma Delegação de aplicação. As decisões no Painel do Aplicador respeitam a Disponibilidade efetiva de cada estudante, incluindo exceções individuais e de grupo.';
$string['applicationstate_teacher'] = 'Gestão direta do Questionário';
$string['applicators'] = 'Contas elegíveis';
$string['attemptclosedmessage'] = 'Sua tentativa neste Questionário foi finalizada.';
$string['attemptclosedtitle'] = 'Tentativa finalizada';
$string['attemptduration'] = 'Duração';
$string['attemptfinished'] = 'Término';
$string['attemptfinishedbyincident'] = 'Encerrada por ocorrência';
$string['attemptnumber'] = 'Tentativa {$a}';
$string['attemptpreauthorized'] = 'Pré-autorizada';
$string['attemptstarted'] = 'Início';
$string['attemptstate_abandoned'] = 'Abandonada';
$string['attemptstate_finished'] = 'Concluída';
$string['attemptstate_inprogress'] = 'Em andamento';
$string['attemptstate_overdue'] = 'Tempo esgotado';
$string['authorisationvalidity'] = 'Validade da autorização de tentativa';
$string['authorisationvalidity_desc'] = 'Número de minutos inteiros durante os quais uma autorização de tentativa não consumida ' .
    'permanece válida.';
$string['authorizationperiodend'] = 'Fechamento do Questionário';
$string['authorizationperiodinactive'] = 'O Período de disponibilidade do Questionário não está ativo; esta solicitação não pode ser decidida.';
$string['authorizationperiodstart'] = 'Abertura do Questionário';
$string['backtoquiz'] = 'Voltar ao Questionário';
$string['columnall'] = 'Todas';
$string['columnauthorized'] = 'Autorizadas';
$string['columnauthorizedempty'] = 'Não há autorizações aguardando início.';
$string['columncompleted'] = 'Concluídas';
$string['columncompletedempty'] = 'Não há tentativas concluídas.';
$string['columninprogress'] = 'Em andamento';
$string['columninprogressempty'] = 'Não há tentativas em andamento.';
$string['columnrequested'] = 'Solicitadas';
$string['currentapplicators'] = 'Equipe de aplicação atual';
$string['currentpreauthorizations'] = 'Pré-autorizações vigentes';
$string['delegationincluded'] = 'Delegação de aplicação incluída.';
$string['delegationlocktimeout'] = 'Outra atualização da equipe de aplicação está em andamento. Tente novamente.';
$string['delegationnotfound'] = 'A Delegação de aplicação selecionada não pertence a este Questionário.';
$string['delegationorigin'] = 'Origem';
$string['delegationorigin_direct'] = 'Inclusão direta';
$string['delegationorigin_invite'] = 'Convite';
$string['delegationorigin_unknown'] = 'Origem desconhecida';
$string['delegationperiodclosed'] = 'O Questionário está fechado para o aceite de convite.';
$string['delegationrevoked'] = 'Delegação de aplicação revogada.';
$string['eligiblestudents'] = 'Estudantes elegíveis';
$string['enable'] = 'Habilitar Liberação Presencial';
$string['enable_help'] = 'A Liberação Presencial vale durante o período de disponibilidade configurado no próprio Questionário.';
$string['eventattemptfinishedbyincident'] = 'Tentativa finalizada por ocorrência';
$string['eventattemptfinishedbyincidentdesc'] = 'O usuário {$a->actorid} registrou a ocorrência {$a->incidentid} e finalizou a tentativa {$a->attemptid} (tentativa {$a->attemptnumber}) do estudante {$a->studentid}.';
$string['eventconfigurationupdated'] = 'Configuração da Liberação Presencial atualizada';
$string['eventdelegationcreated'] = 'Delegação de aplicação criada';
$string['eventdelegationidempotent'] = 'Delegação de aplicação incluída novamente';
$string['eventdelegationupdated'] = 'Delegação de aplicação atualizada';
$string['eventincidentrecorded'] = 'Ocorrência operacional registrada';
$string['eventincidentrecordeddesc'] = 'O usuário {$a->actorid} registrou a ocorrência {$a->incidentid} na tentativa {$a->attemptid} (tentativa {$a->attemptnumber}) do estudante {$a->studentid}.';
$string['eventinvitationinvalid'] = 'Uso inválido de convite';
$string['eventinvitationlinkretrieved'] = 'Link do convite recuperado';
$string['eventinvitationupdated'] = 'Convite atualizado';
$string['eventpreauthorizationgranted'] = 'Pré-autorização concedida';
$string['eventpreauthorizationgranteddesc'] = 'O usuário {$a->actorid} concedeu a Pré-autorização {$a->id} ao estudante {$a->studentid}.';
$string['eventpreauthorizationrevoked'] = 'Pré-autorização revogada';
$string['eventpreauthorizationrevokeddesc'] = 'O usuário {$a->actorid} revogou a Pré-autorização {$a->id} do estudante {$a->studentid}.';
$string['eventqrauthorized'] = 'Autorização por QR Code utilizada';
$string['eventqrauthorizeddesc'] = 'O usuário {$a->actorid} autorizou a solicitação {$a->requestid} do usuário {$a->studentid} usando um QR Code.';
$string['eventqrinvalid'] = 'QR Code de autorização inválido';
$string['eventrequestauthorized'] = 'Solicitação de liberação de tentativa autorizada';
$string['eventrequestauthorizeddesc'] = 'A solicitação {$a->requestid} do estudante {$a->studentid} foi autorizada ' .
    'pelo usuário {$a->actorid}.';
$string['eventrequestconsumed'] = 'Autorização de tentativa consumida';
$string['eventrequestconsumeddesc'] = 'A solicitação {$a->requestid} do estudante {$a->studentid} foi consumida ' .
    'pela tentativa {$a->attemptnumber}.';
$string['eventrequestcreated'] = 'Solicitação de liberação de tentativa criada';
$string['eventrequestcreateddesc'] = 'A solicitação de liberação {$a->requestid} foi criada para o estudante ' .
    '{$a->studentid}.';
$string['eventrequestexpired'] = 'Solicitação de liberação de tentativa ou autorização expirada';
$string['eventrequestexpireddesc'] = 'A solicitação {$a->requestid} ou sua autorização não utilizada expirou para ' .
    'o estudante {$a->studentid}.';
$string['eventrequestrejected'] = 'Solicitação de liberação rejeitada';
$string['eventrequestrejecteddesc'] = 'O operador {$a->actorid} rejeitou a solicitação {$a->requestid} do estudante {$a->studentid}.';
$string['eventrequeststarting'] = 'Início da criação de tentativa autorizada';
$string['eventrequeststartingdesc'] = 'A solicitação {$a->requestid} do estudante {$a->studentid} iniciou a ' .
    'criação da tentativa {$a->attemptnumber}.';
$string['grantpreauthorization'] = 'Pré-autorizar estudantes selecionados';
$string['identityfield_idnumber'] = 'Matrícula';
$string['incidentaction'] = 'Ação realizada';
$string['incidentaction_finish'] = 'Ocorrência registrada e tentativa finalizada';
$string['incidentaction_record'] = 'Ocorrência registrada';
$string['incidentalreadyfinished'] = 'A tentativa já havia sido finalizada pelo estudante. A ocorrência foi registrada sem encerramento adicional.';
$string['incidentattemptnumber'] = 'Tentativa';
$string['incidentauthorunknown'] = 'Usuário removido';
$string['incidentcancel'] = 'Cancelar';
$string['incidentconfirmback'] = 'Voltar';
$string['incidentconfirmfinish'] = 'Confirmar finalização da prova';
$string['incidentconfirmwarning'] = 'Esta ação é irreversível para esta tentativa. As respostas salvas até este instante serão enviadas imediatamente e o estudante não poderá continuar respondendo.';
$string['incidentcount'] = '{$a} ocorrência(s)';
$string['incidentdescription'] = 'Descrição da ocorrência';
$string['incidentdescriptionplaceholder'] = 'Descreva a ocorrência observada durante a aplicação...';
$string['incidentdescriptionrequired'] = 'Informe uma descrição para a ocorrência.';
$string['incidenthistory'] = 'Ocorrências registradas';
$string['incidenthistoryempty'] = 'Nenhuma ocorrência registrada nesta tentativa.';
$string['incidentinvalidattempt'] = 'A tentativa selecionada não pertence a este Questionário ou é uma pré-visualização.';
$string['incidentinvalidattemptstate'] = 'Não é possível registrar ocorrência para uma tentativa neste estado.';
$string['incidentmodaltitle'] = 'Registrar ocorrência';
$string['incidentnotecontent'] = '[Liberação Presencial] Questionário: {$a->quizname} | Tentativa {$a->attemptnumber} | Ação: {$a->action} | Descrição: {$a->description}';
$string['incidentrecord'] = 'Registrar ocorrência';
$string['incidentrecordandfinish'] = 'Registrar ocorrência e finalizar a prova';
$string['incidentrecorded'] = 'Ocorrência registrada.';
$string['incidentrecordedandfinished'] = 'Ocorrência registrada e tentativa finalizada.';
$string['incidentrecordedat'] = 'Registrado em';
$string['incidentresponsible'] = 'Responsável';
$string['incidentsactionall'] = 'Todas as ações';
$string['incidentsempty'] = 'Nenhuma ocorrência foi registrada neste Questionário.';
$string['incidentsfilteraction'] = 'Ação realizada';
$string['incidentsfilterstudent'] = 'Estudante';
$string['incidentspage'] = 'Ocorrências';
$string['incidenttimeout'] = 'Não foi possível confirmar se a ocorrência foi registrada. Verifique o histórico de ocorrências antes de tentar novamente.';
$string['ineligiblestudent'] = 'Somente usuários com permissão para tentar este Questionário podem ser pré-autorizados.';
$string['ineligibleuser'] = 'Uma ou mais contas selecionadas não podem receber uma Delegação de aplicação.';
$string['invitationaccept'] = 'Aceitar convite';
$string['invitationacceptbutton'] = 'Aceitar convite';
$string['invitationaccepted'] = 'Você agora faz parte da equipe de aplicação.';
$string['invitationacceptintro'] = 'Aceite este convite para tornar-se Aplicador deste Questionário.';
$string['invitationalreadyaccepted'] = 'Você já possui uma Delegação de aplicação vigente.';
$string['invitationcopied'] = 'Link do convite copiado.';
$string['invitationcopy'] = 'Copiar link do convite';
$string['invitationcopylegacy'] = 'Este convite foi criado antes da cópia posterior estar disponível. Regenere-o para habilitar a cópia; o link anterior deixará de funcionar.';
$string['invitationcopyunavailable'] = 'Não é possível copiar o convite. Peça ajuda ao administrador do site ou regenere o convite para substituir o link anterior.';
$string['invitationcourse'] = 'Disciplina';
$string['invitationdisable'] = 'Desativar convite';
$string['invitationdisabled'] = 'Convite desativado.';
$string['invitationexpiredat'] = 'O convite expirou em {$a}';
$string['invitationexpires'] = 'O convite expira em: {$a}';
$string['invitationgenerate'] = 'Gerar convite';
$string['invitationgenerated'] = 'Convite gerado';
$string['invitationinvalid'] = 'Este convite é inválido ou não está mais disponível.';
$string['invitationlink'] = 'Link do convite';
$string['invitationlinkwarning'] = 'Regenerar o convite invalida o link anterior.';
$string['invitationperiod'] = 'Período de disponibilidade do Questionário';
$string['invitationquiz'] = 'Questionário';
$string['invitationregenerate'] = 'Regenerar convite';
$string['invitationreturn'] = 'Voltar à gestão do convite';
$string['invitationstale'] = 'Este convite foi alterado. Recarregue a página antes de tentar novamente.';
$string['invitationstate_active'] = 'O convite está ativo.';
$string['invitationstate_disabled'] = 'O convite está desativado.';
$string['invitationstate_expired'] = 'O convite expirou.';
$string['invitationstate_none'] = 'Nenhum convite foi gerado.';
$string['invitationteacher'] = 'Convite gerado por';
$string['invitationunavailable'] = 'Habilite a Liberação Presencial e verifique se o Questionário ainda não fechou antes de gerar um convite.';
$string['inviteapplicatorsheading'] = 'Convidar aplicadores';
$string['inviteapplicatorsheading_help'] = 'Gere um link para que uma Conta elegível entre no Moodle e aceite o convite. O link ativo pode ser copiado novamente.';
$string['manageapplicators'] = 'Gerenciar equipe de aplicação';
$string['myapplications'] = 'Minhas Aplicações';
$string['noaccountselected'] = 'Nenhuma conta selecionada.';
$string['noapplications'] = 'Não há aplicações atuais ou futuras disponíveis para você.';
$string['openapplication'] = 'Abrir painel';
$string['operationalqueue'] = 'Fila operacional';
$string['panelconnectionerror'] = 'Não foi possível atualizar o Painel do Aplicador. A conexão com o servidor está indisponível. Tentando reconectar automaticamente.';
$string['panelfiltercolumns'] = 'Filtrar colunas';
$string['panelsearch'] = 'Buscar estudante';
$string['panelsearchplaceholder'] = 'Buscar por nome ou identificação do estudante...';
$string['panelupdateerror'] = 'Não foi possível atualizar o Painel do Aplicador. Recarregue a página para verificar o acesso.';
$string['pendingrequests'] = 'Solicitações pendentes';
$string['pluginname'] = 'Liberação Presencial';
$string['preauthorizationgranted'] = 'Pré-autorização concedida.';
$string['preauthorizationnotfound'] = 'Pré-autorização não encontrada neste Questionário.';
$string['preauthorizationrevoked'] = 'Pré-autorização revogada.';
$string['preauthorizeddescription'] = 'Você está pré-autorizado a iniciar tentativas sem liberação presencial. As demais verificações do Questionário continuam valendo.';
$string['preauthorizedstudents'] = 'Estudantes pré-autorizados';
$string['privacy:exportpath:delegation'] = 'Delegação de aplicação';
$string['privacy:exportpath:incident'] = 'Ocorrência';
$string['privacy:exportpath:preauthorization'] = 'Pré-autorizações';
$string['privacy:exportpath:request'] = 'Solicitação de liberação';
$string['privacy:metadata'] = 'A regra de acesso Liberação Presencial armazena Delegações de aplicação, dados do ciclo de vida dos Convites, solicitações de liberação de estudantes e ocorrências operacionais.';
$string['privacy:metadata:delegation'] = 'Registros de Delegação de aplicação de um Questionário.';
$string['privacy:metadata:delegation:origin'] = 'A origem que criou a Delegação.';
$string['privacy:metadata:delegation:quizid'] = 'O Questionário que recebeu a Delegação.';
$string['privacy:metadata:delegation:revokedby'] = 'A conta que revogou a Delegação.';
$string['privacy:metadata:delegation:timecreated'] = 'O instante em que a Delegação foi criada.';
$string['privacy:metadata:delegation:timemodified'] = 'O instante da última alteração da Delegação.';
$string['privacy:metadata:delegation:timerevoked'] = 'O instante em que a Delegação foi revogada.';
$string['privacy:metadata:delegation:userid'] = 'A conta que recebeu a Delegação.';
$string['privacy:metadata:incident'] = 'Ocorrências operacionais imutáveis registradas sobre tentativas de um Questionário.';
$string['privacy:metadata:incident:action'] = 'A ação operacional realizada (apenas registro ou finalização da tentativa).';
$string['privacy:metadata:incident:attemptid'] = 'A tentativa do Questionário associada à ocorrência.';
$string['privacy:metadata:incident:attemptnumber'] = 'O número da tentativa associada à ocorrência.';
$string['privacy:metadata:incident:createdby'] = 'O operador que registrou a ocorrência.';
$string['privacy:metadata:incident:description'] = 'A descrição da ocorrência registrada.';
$string['privacy:metadata:incident:noteid'] = 'A anotação do Moodle vinculada a esta ocorrência, quando criada.';
$string['privacy:metadata:incident:quizid'] = 'O Questionário associado à ocorrência.';
$string['privacy:metadata:incident:timecreated'] = 'O instante em que a ocorrência foi registrada.';
$string['privacy:metadata:incident:userid'] = 'O estudante associado à ocorrência.';
$string['privacy:metadata:invite'] = 'Informações sobre o convite vigente gerado por um Professor do Questionário.';
$string['privacy:metadata:invite:createdby'] = 'O identificador do usuário que gerou o convite.';
$string['privacy:metadata:invite:generation'] = 'A geração do convite.';
$string['privacy:metadata:invite:quizid'] = 'O Questionário associado ao Convite.';
$string['privacy:metadata:invite:state'] = 'O estado operacional do convite.';
$string['privacy:metadata:invite:timecreated'] = 'Quando o convite foi gerado.';
$string['privacy:metadata:invite:timeexpires'] = 'O instante limite para utilização do convite.';
$string['privacy:metadata:invite:timemodified'] = 'Quando o convite foi alterado pela última vez.';
$string['privacy:metadata:invite:tokenencrypted'] = 'O token criptografado do convite.';
$string['privacy:metadata:invite:tokenhash'] = 'Uma derivação não reversível do token do Convite.';
$string['privacy:metadata:log'] = 'As ações de Liberação Presencial, incluindo identificadores dos usuários, justificativas de rejeição e registros de ocorrências, são registradas nos logs do Moodle para auditoria.';
$string['privacy:metadata:notes'] = 'As ocorrências operacionais são espelhadas nas Anotações (Notes) nativas do Moodle com escopo de disciplina quando o recurso está habilitado.';
$string['privacy:metadata:preauthorization'] = 'Pré-autorizações individuais de estudantes e responsáveis por sua concessão ou revogação.';
$string['privacy:metadata:preauthorization:createdby'] = 'Professor que concedeu a Pré-autorização.';
$string['privacy:metadata:preauthorization:quizid'] = 'Identificador do Questionário.';
$string['privacy:metadata:preauthorization:revokedby'] = 'Professor que revogou a Pré-autorização.';
$string['privacy:metadata:preauthorization:timecreated'] = 'Instante da concessão.';
$string['privacy:metadata:preauthorization:timemodified'] = 'Instante da última alteração.';
$string['privacy:metadata:preauthorization:timerevoked'] = 'Instante da revogação.';
$string['privacy:metadata:preauthorization:userid'] = 'Estudante pré-autorizado.';
$string['privacy:metadata:request'] = 'Uma solicitação associa estudante, Questionário e número de tentativa, com estado e datas.';
$string['privacy:metadata:request:active'] = 'Indica se a Solicitação está ativa para a tentativa.';
$string['privacy:metadata:request:attemptnumber'] = 'O número da próxima tentativa do Questionário coberta pela solicitação.';
$string['privacy:metadata:request:expiresat'] = 'O instante absoluto de expiração da solicitação pendente ou autorização não utilizada.';
$string['privacy:metadata:request:preauthorizationid'] = 'A Pré-autorização usada para autorizar esta Solicitação.';
$string['privacy:metadata:request:qrexpiresat'] = 'O prazo de validade do token temporário do QR Code.';
$string['privacy:metadata:request:qrtokenhash'] = 'Derivação irreversível do token temporário do QR Code.';
$string['privacy:metadata:request:quizid'] = 'O Questionário associado à solicitação.';
$string['privacy:metadata:request:rejectionreason'] = 'A justificativa integral da rejeição vigente.';
$string['privacy:metadata:request:state'] = 'O estado atual da solicitação.';
$string['privacy:metadata:request:timecreated'] = 'O instante em que a solicitação foi criada.';
$string['privacy:metadata:request:timemodified'] = 'O instante da última mudança de estado da solicitação.';
$string['privacy:metadata:request:userid'] = 'O estudante que criou a solicitação.';
$string['qrinvalid'] = 'Este QR Code é inválido ou expirou.';
$string['qrsuccess'] = 'A solicitação foi autorizada.';
$string['qrtitle'] = 'Autorizar solicitação';
$string['qrwaiting'] = 'Apresente este QR Code ao professor ou aplicador.';
$string['queueactions'] = 'Decisões';
$string['queueauthorize'] = 'Autorizar';
$string['queueempty'] = 'Não há solicitações que admitam ação.';
$string['queueexpiresat'] = 'Válida até';
$string['queuereject'] = 'Rejeitar';
$string['queuerejectconfirm'] = 'Confirmar rejeição';
$string['queuerequested'] = 'Solicitado em';
$string['queuestateauthorized'] = 'Autorizado';
$string['queuestatepending'] = 'Pendente';
$string['queuestaterejected'] = 'Rejeitado';
$string['queuestatus'] = 'Estado';
$string['queuestudent'] = 'Estudante';
$string['rejectionjustificationrequired'] = 'Exigir justificativa de rejeição';
$string['rejectionjustificationrequired_desc'] = 'Exige uma justificativa ao rejeitar uma solicitação de liberação.';
$string['rejectionreason'] = 'Justificativa de rejeição';
$string['rejectionreasonrequired'] = 'Informe uma justificativa para rejeitar esta solicitação.';
$string['requestattemptalreadyexists'] = 'Uma tentativa já foi criada para esta solicitação. ' .
    'Volte ao Questionário para retomá-la.';
$string['requestauthorized'] = 'Sua solicitação foi autorizada. Continue para iniciar sua tentativa.';
$string['requestconnectionerror'] = 'Não foi possível atualizar sua Solicitação de liberação. A conexão com o servidor está indisponível. Esta página continuará tentando se reconectar automaticamente.';
$string['requestconsumed'] = 'Esta autorização já foi utilizada. Volte ao Questionário para continuar sua tentativa.';
$string['requestdescription'] = 'Para iniciar uma nova tentativa, é necessária a liberação presencial. A solicitação ' .
    'aparecerá em uma página de espera com atualização automática.';
$string['requestexpired'] = 'Esta solicitação ou sua autorização não utilizada expirou. Volte ao Questionário e ' .
    'inicie uma nova solicitação.';
$string['requestnotfound'] = 'A solicitação de liberação não foi encontrada.';
$string['requestnotrevisable'] = 'Esta solicitação não pode mais ser revisada. Atualize a fila.';
$string['requestpending'] = 'Sua solicitação de liberação está pendente. Mantenha esta página aberta enquanto o ' .
    'estado é atualizado automaticamente.';
$string['requestpolling'] = 'Esta página verifica automaticamente se houve atualização a cada cinco segundos.';
$string['requestrejected'] = 'Rejeitado. Você pode voltar ao Questionário e solicitar a liberação novamente.';
$string['requeststartattempt'] = 'Iniciar tentativa';
$string['requeststarting'] = 'Sua tentativa está sendo iniciada. Mantenha esta página aberta enquanto o carregamento é concluído.';
$string['requestupdateerror'] = 'Não foi possível atualizar sua Solicitação de liberação. Volte ao Questionário para verificar a situação.';
$string['requestvalidity'] = 'Validade da solicitação de liberação';
$string['requestvalidity_desc'] = 'Número de minutos inteiros durante os quais uma solicitação de liberação pendente ' .
    'permanece válida.';
$string['requestwaittitle'] = 'Aguardando liberação presencial';
$string['revokeapplicator'] = 'Revogar';
$string['revokepreauthorization'] = 'Revogar Pré-autorização de {$a}';
$string['ruleisdisabled'] = 'A Liberação Presencial não está habilitada neste Questionário.';
$string['taskexpireinvitations'] = 'Expirar convites';
$string['taskexpirerequests'] = 'Expirar solicitações vencidas e autorizações não utilizadas';
