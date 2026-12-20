# Não criar uma interface própria de auditoria

O plugin emitirá eventos Moodle para todas as ações auditáveis, mas não oferecerá telas próprias para consultar esses eventos. Professores e auditores utilizarão os mecanismos de log e relatórios já disponíveis na instalação, e a duração do histórico seguirá a retenção configurada para o armazenamento de logs. Essa escolha evita duplicar dados e controles de acesso, aceitando que a experiência e o tempo disponível de consulta dependam da configuração institucional do Moodle.

## Exceção registrada: histórico de Ocorrências do Questionário para o Professor

O registro estruturado de **Ocorrências** vinculadas às tentativas de um Questionário constitui uma exceção explícita a esta decisão. Além de emitir eventos Moodle para auditoria e espelhar cada ocorrência nas Anotações (*Notes*) nativas do Moodle com escopo de disciplina, o plugin disponibiliza ao Professor (usuários com `mod/quiz:manage` no contexto do Questionário) uma página própria de listagem e filtragem de Ocorrências no menu do Questionário, acessível inclusive após o fechamento da prova. Essa exceção preserva um histórico operacional direto e imutável por Questionário para desdobramentos acadêmicos, sem abrir acesso a logs de auditoria nem a Aplicadores após o encerramento da aplicação.
