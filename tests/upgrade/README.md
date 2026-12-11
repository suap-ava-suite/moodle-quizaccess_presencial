# Teste de atualização com convite legado

Este procedimento usa uma instalação Moodle descartável, com banco e diretório de dados vazios. Não o execute em uma instalação existente: ele instala o Moodle e substitui os arquivos do plugin. É necessário ter PHP e os requisitos do Moodle instalados, além de uma cópia deste repositório com o commit `9be9d95` disponível.

1. Configure `MOODLE_DIR` para uma cópia limpa do Moodle compatível e `PLUGIN_SOURCE` para esta cópia do repositório. Configure nela um `config.php` que aponte para o banco e diretório de dados descartáveis. A pasta `mod/quiz/accessrule/presencial` não deve existir.
2. Instale o código anterior e o banco:

   ```sh
   mkdir "$MOODLE_DIR/mod/quiz/accessrule/presencial"
   git -C "$PLUGIN_SOURCE" archive 9be9d95 | tar -x -C "$MOODLE_DIR/mod/quiz/accessrule/presencial"
   php "$MOODLE_DIR/admin/cli/install_database.php" --agree-license --adminpass='Moodle-Test_2026!' --fullname='Teste de atualização' --shortname=teste-upgrade
   ```

3. Guarde temporariamente o convite criado pela API pública. `STATE_FILE` deve ser um caminho ainda inexistente em um diretório privado, acessível ao PHP. O arquivo contém um segredo e deve ser apagado se o procedimento falhar.

   ```sh
   export MOODLE_DIR PRESENCIAL_DISPOSABLE_SITE=yes
   STATE_DIR="$(mktemp -d)"
   STATE_FILE="$STATE_DIR/legacy-invitation.json"
   php "$PLUGIN_SOURCE/tests/upgrade/legacy_invitation.php" create "$STATE_FILE"
   ```

4. Substitua somente na instalação descartável o diretório do plugin pela versão atual desta cópia de trabalho e execute o upgrade real:

   ```sh
   rm -rf "$MOODLE_DIR/mod/quiz/accessrule/presencial"
   mkdir "$MOODLE_DIR/mod/quiz/accessrule/presencial"
   tar -C "$PLUGIN_SOURCE" --exclude=.git --exclude=.agents --exclude=.codex -cf - . | tar -x -C "$MOODLE_DIR/mod/quiz/accessrule/presencial"
   php "$MOODLE_DIR/admin/cli/upgrade.php" --non-interactive
   php "$PLUGIN_SOURCE/tests/upgrade/legacy_invitation.php" verify "$STATE_FILE"
   rmdir "$(dirname "$STATE_FILE")"
   ```

A segunda fase confirma que o link anterior continua válido, mas não pode ser copiado; então regenera o convite e verifica que o anterior deixou de ser válido e o novo pode ser recuperado. O arquivo temporário é apagado quando todas as verificações passam.


# Teste de atualização das Delegações sem datas próprias

Use o mesmo procedimento de instalação descartável acima, com o commit `aeebc08`
como versão anterior do plugin. O script exige a versão instalada `2026112602`.
Na etapa 3, execute:

```sh
php "$PLUGIN_SOURCE/tests/upgrade/legacy_delegations.php" create "$STATE_FILE"
```

Depois de substituir o plugin e executar a atualização real do Moodle, use:

```sh
php "$PLUGIN_SOURCE/tests/upgrade/legacy_delegations.php" verify "$STATE_FILE"
rmdir "$(dirname "$STATE_FILE")"
```

Para verificar também a retomada após a remoção das colunas e antes do savepoint,
execute os comandos abaixo depois da atualização e antes de `verify`, somente
nessa instalação descartável. Eles fazem o Moodle repetir a etapa de migração
com o esquema já atualizado:

```sh
php "$MOODLE_DIR/admin/cli/cfg.php" --component=quizaccess_presencial --name=version --set=2026112602
php "$MOODLE_DIR/admin/cli/cfg.php" --name=allversionshash --unset
php "$MOODLE_DIR/admin/cli/upgrade.php" --non-interactive
```

A primeira fase cria Delegações expiradas, reincluídas e revogadas, e desabilita a
Liberação Presencial. A segunda verifica pela API pública que a atualização
preserva a concessão mais recente não revogada de cada usuário, inclusive uma
concessão cujo período terminou sem alteração das datas, e que reabilitar recupera
a mesma equipe. Concessões já expiradas não são recuperadas se a abertura ou o
fechamento tiver mudado antes da atualização; uma nova inclusão continua criando
outra Delegação. Também
confirma que concessões substituídas e revogadas permanecem encerradas, que uma
revogação mais recente não recupera uma concessão antiga e que a tarefa de
expiração foi removida. Um conjunto adicional simula registros legados sem
timestamps e verifica que somente sua concessão mais recente é recuperada.

# Teste de remoção das datas próprias da Liberação Presencial

Use a instalação descartável descrita acima, com o commit `7c83299` como versão
anterior (`2026113000`). Na etapa de criação do estado, execute:

```sh
php "$PLUGIN_SOURCE/tests/upgrade/legacy_quiz_period.php" create "$STATE_FILE"
```

Depois de substituir o plugin e executar a atualização real do Moodle, use:

```sh
php "$PLUGIN_SOURCE/tests/upgrade/legacy_quiz_period.php" verify "$STATE_FILE"
rmdir "$(dirname "$STATE_FILE")"
```

O teste cria datas próprias diferentes das datas gerais do Questionário e
verifica que a atualização remove as colunas obsoletas, preservando exatamente
a disponibilidade nativa e a habilitação. As datas removidas não são migradas.
A etapa de remoção também pode ser repetida com a versão instalada ajustada para
`2026113000`, seguindo os comandos de `cfg.php` acima, para verificar a retomada
com as colunas já ausentes.
