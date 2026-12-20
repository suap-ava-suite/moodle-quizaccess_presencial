# Liberação Presencial

Este contexto reúne os conceitos usados para controlar presencialmente o início de tentativas em Questionários do Moodle e para delegar essa operação sem conceder acesso acadêmico adicional.

## Language

**Questionário**:
A atividade avaliativa do Moodle à qual a Liberação Presencial se aplica. Neste contexto, toda avaliação presencial é um Questionário.
_Avoid_: avaliação (quando for necessário identificar a atividade Moodle com precisão)

**Professor**:
Um usuário que possui a permissão contextual para administrar o Questionário, independentemente do nome de seu papel no Moodle.
_Avoid_: Gestor do Questionário, professor-editor

**Liberação Presencial**:
A capacidade que condiciona o início de uma tentativa de Questionário a uma decisão presencial válida ou a uma Pré-autorização vigente e permite delegar essa operação a usuários autenticados.
_Avoid_: mecanismo de autorização presencial, autorização presencial (quando se referir à capacidade completa)

**Aplicador**:
Um usuário autenticado do Moodle que recebeu autorização temporária e restrita para operar a Liberação Presencial de um Questionário, sem precisar estar matriculado na disciplina.
_Avoid_: fiscal, coordenador, professor aplicador

**Conta elegível**:
Uma conta Moodle confirmada, não excluída, não suspensa, diferente da conta de visitante e capaz de autenticar-se. Papel, matrícula, curso e categoria não determinam elegibilidade.
_Avoid_: usuário da disciplina, servidor, docente

**Delegação de aplicação**:
A relação que torna um usuário Aplicador de um Questionário, sem criar matrícula ou atribuição de papel no Moodle. Ela não tem datas próprias: produz efeito sobre as Solicitações de liberação feitas dentro da Disponibilidade efetiva de cada estudante e acompanha as datas atuais do Questionário, inclusive quando ele é adiado, prorrogado ou reaberto. Pode ser concedida a qualquer momento, mesmo com o Questionário fechado ou a Liberação Presencial desabilitada. A suspensão da conta e a desabilitação da Liberação Presencial interrompem temporariamente seu efeito; somente a revogação a encerra definitivamente, e uma nova concessão cria outra Delegação.
_Avoid_: permissão de curso, papel de aplicador, matrícula de aplicador

**Período de disponibilidade do Questionário**:
O intervalo geral de abertura e fechamento configurado no Questionário, sem considerar exceções individuais ou de grupo. A Liberação Presencial não tem período próprio: este período determina a validade do Convite por link e a presença do Questionário no Painel do Aplicador. Qualquer um dos limites pode estar ausente; sem fechamento, a autoridade dura até a revogação da Delegação ou a desabilitação da Liberação Presencial.
_Avoid_: Período de Autorização, período da aplicação, Sessão de Aplicação

**Disponibilidade efetiva do estudante**:
O intervalo em que o Moodle permite que um estudante específico inicie uma tentativa, resultante do Período de disponibilidade do Questionário e das exceções individuais ou de grupo desse estudante. Uma Solicitação de liberação só pode ser decidida, por um Professor ou pela equipe atual de Aplicadores, enquanto o estudante que a criou estiver nessa disponibilidade, mesmo antes da abertura ou depois do fechamento gerais. Da mesma forma, uma Pré-autorização só autoriza Solicitações criadas dentro dela.
_Avoid_: período do estudante, período da exceção

**Solicitação de liberação**:
O pedido temporário criado automaticamente quando um estudante tenta iniciar sua próxima tentativa de um Questionário sujeito à Liberação Presencial. Normalmente aguarda a decisão de um Professor ou Aplicador presente; quando o estudante tem Pré-autorização vigente, nasce já autorizado, com sua Autorização de tentativa, e não admite revisão. Pendente, ele expira após 15 minutos se não for decidido, ou antes, no fim da Disponibilidade efetiva do estudante, e cliques repetidos retornam à mesma solicitação pendente sem renovar esse prazo; desabilitar a Liberação Presencial encerra-o definitivamente.
_Avoid_: solicitação de prova, pedido de acesso ao curso

**Autorização de tentativa**:
A decisão temporária e de uso único que permite ao estudante iniciar sua próxima tentativa, com validade administrativa padrão de 5 minutos. Uma autorização já reclamada para iniciar uma tentativa conclui essa criação antes de ser consumida; desabilitar a Liberação Presencial ou revogar a Pré-autorização que a gerou encerra apenas autorizações ainda não reclamadas, e retomar uma tentativa criada não exige nova autorização.
_Avoid_: autorização do estudante, autorização permanente do Questionário

**Pré-autorização**:
A decisão antecipada de um Professor que dispensa um estudante específico, ou os membros atuais de um grupo da disciplina, da decisão presencial em um Questionário, sem motivo registrado. Não é uma Autorização de tentativa: a cada nova tentativa, gera uma Autorização de tentativa de uso único. Como a Delegação, não tem datas próprias: produz efeito somente dentro da Disponibilidade efetiva do estudante e acompanha as datas atuais do Questionário, inclusive quando ele é adiado, prorrogado ou reaberto. Pode ser concedida a qualquer momento, mesmo com o Questionário fechado ou a Liberação Presencial desabilitada. A desabilitação interrompe temporariamente seu efeito; somente a revogação a encerra definitivamente, e uma nova concessão cria outra Pré-autorização.
_Avoid_: dispensa, liberação domiciliar, autorização permanente, isenção da regra

**Decisão vigente**:
A decisão mais recente sobre uma Solicitação de liberação ainda revisável. Ela substitui operacionalmente a decisão anterior, enquanto cada alteração permanece registrada como evento no log do Moodle.
_Avoid_: decisão definitiva, histórico de decisões do plugin

**Inclusão direta**:
A forma de conceder uma Delegação de aplicação pela seleção de um usuário Moodle pelo professor, sem utilizar um link.
_Avoid_: convite direto, convite sem link

**Convite por link**:
A forma aberta de oferecer uma Delegação de aplicação. Qualquer usuário autenticado com uma conta Moodle ativa pode acessar o único link vigente do Questionário e aceitar tornar-se Aplicador antes ou durante o Período de disponibilidade do Questionário; o Professor pode copiá-lo novamente enquanto estiver ativo. Diferentemente da Delegação, o convite expira definitivamente no fechamento do Questionário e não volta a valer se ele for reaberto; sem fechamento, vale até ser desativado ou regenerado.
_Avoid_: convite individual, link público, Inclusão direta

**Painel do Aplicador**:
A página autônoma do Moodle em que um Aplicador encontra os Questionários com Delegação não revogada, opera Solicitações de liberação e acompanha em tempo real as tentativas autorizadas, em andamento e concluídas em quatro colunas (Solicitadas, Autorizadas, Em andamento e Concluídas), sem precisar acessar a disciplina ou a página do Questionário. Um Questionário aparece enquanto seu Período de disponibilidade for atual, futuro ou sem fechamento, enquanto sua Fila operacional tiver alguma Solicitação ou enquanto houver tentativas reais em andamento (excluindo pré-visualizações); fora disso, ele some e o acesso aos dados dos estudantes e às Ocorrências termina, mas a Delegação é preservada e o Questionário volta a aparecer se for reaberto. O item de navegação Minhas Aplicações fica oculto quando nenhum Questionário do usuário atende a essas condições.
_Avoid_: painel da disciplina, painel de coordenação

**Ocorrência**:
O registro operacional imutável feito por um Aplicador ou Professor sobre uma tentativa real (em andamento ou concluída) de um estudante no Questionário, descrevendo intercorrências ou irregularidades observadas durante a aplicação presencial. Pode ser apenas registrada (mantendo a tentativa aberta) ou, em tentativas em andamento e mediante confirmação explícita, acompanhada do encerramento imediato da tentativa no Moodle. Cada Ocorrência é preservada no histórico do Questionário para consulta permanente do Professor, auditada pela Events API e espelhada nas Anotações (*Notes*) nativas do Moodle com escopo de disciplina quando o recurso está habilitado.
_Avoid_: advertência disciplinar, observação da fila, punição acadêmica

**Fila operacional**:
O conjunto paginado de Solicitações de liberação que ainda admitem ação do Aplicador. Em cada Questionário, solicitações pendentes aparecem da mais antiga para a mais recente, seguidas das decisões ainda revisáveis da mais recente para a mais antiga. Solicitações consumidas, expiradas ou definitivas, inclusive as autorizadas por Pré-autorização, permanecem somente nos registros de auditoria.
_Avoid_: histórico do Aplicador, lista completa de solicitações

**Identidade operacional do estudante**:
O conjunto mínimo de informações exibido ao Aplicador para distinguir o estudante: nome completo, foto de perfil e somente os campos de identidade disponibilizados pela configuração institucional. Não inclui acesso ao perfil nem outros dados pessoais ou acadêmicos.
_Avoid_: perfil do estudante, cadastro do estudante

**QR Code de autorização**:
A representação temporária de uma Solicitação de liberação exibida ao estudante e lida por um Professor ou Aplicador. Depois das validações de identidade, escopo e vigência, sua leitura autoriza imediatamente a próxima tentativa, sem uma confirmação adicional.
_Avoid_: QR Code de convite, comprovante de autorização
