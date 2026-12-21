# Atualizações do Gaspar pelo GitHub

**Objetivo** — O mantenedor publica uma versão assinada. O administrador de cada cliente escolhe quando aplicar. O Gaspar testa a atualização em outra pasta e em outro banco MySQL local. Só depois da validação o link `current` passa a apontar para a candidata. O cliente continua com o banco anterior e uma cópia dos anexos.

## 1. Quem faz o quê

| Momento | Responsável | Ação |
|---|---|---|
| Antes da primeira distribuição | Mantenedor | Validar o ambiente, gerar e guardar a chave privada e distribuir a chave pública por canal confiável. |
| A cada versão | Mantenedor | Revisar mudanças, selecionar origens aceitas, criar a tag, executar o build, ensaiar e publicar a Release. |
| Uma vez por cliente | Responsável técnico | Preparar PHP, MySQL, permissões, pasta e servidor web. Escolher instalação nova ou adoção. |
| Ao atualizar | Administrador | Suspender integrações que escrevem no banco, verificar a versão e confirmar. Acompanhar o histórico e testar o acesso. |
| Em cada execução | Gaspar | Verificar assinatura, origem, hashes e versão. Baixar arquivos novos e alterados, montar a pasta, bloquear acessos, fazer backup, restaurar em outro banco, migrar, validar e ativar. |
| Periodicamente | Responsável técnico | Conferir espaço, restaurabilidade dos backups e política de retenção. O sistema preserva as cópias. |

A publicação ocorre no repositório público `gustavosouto02/Gaspar`. Não é preciso manter outro servidor, cadastrar token no cliente nem instalar Git ou Composer no cliente. O recurso de consulta usa a [API de Releases](https://docs.github.com/en/rest/releases/releases#get-the-latest-release) e o download usa os anexos da Release. Nenhuma informação de negócio é enviada ao GitHub pelo atualizador. O modo offline está na seção 7.

## 2. Requisitos de implantação

- **Ambiente homologado para o ensaio** — macOS, PHP 8.4 e MySQL Community 8.4 local. O mecanismo usa sistema de arquivos POSIX, links simbólicos, `flock` e troca de link por `rename` no mesmo volume. Testar o Linux pretendido antes da distribuição. Windows nativo, MariaDB e hospedagens que bloqueiam processos ou links ficam fora desta primeira versão.
- **PHP** — Usar a mesma série no servidor e na CLI. Instalar as extensões do Laravel e do Composer, inclusive `pdo_mysql`, `intl`, `mbstring`, `xml`, `zip`, `openssl` e `sodium`. Permitir `proc_open`, `symlink`, `flock` e tempo suficiente para a operação. Se o servidor tiver timeout curto, usar a CLI.
- **MySQL** — Disponibilizar `mysql` e `mysqldump` do MySQL 8.4. Usar uma conta dedicada com permissões para leitura, gravação, migração e dump no banco exclusivo do Gaspar e criação e uso dos bancos `gaspar_<16 caracteres hexadecimais>`. Não usar uma conta administrativa global. A conta precisa conseguir inspecionar os objetos do próprio esquema. O atualizador suporta InnoDB, sem views, triggers, rotinas, eventos ou chaves para outros bancos. Impedir qualquer escrita externa durante a atualização.
- **Arquivos** — O usuário que executa PHP deve ter acesso às pastas de controle, leitura e escrita nos dados e permissão para criar versões e substituir o link. Use o mesmo usuário técnico para CLI e servidor. Proteja a raiz com permissões privadas. Disponibilize apenas `current/public` via HTTP. Configure o servidor para resolver o link a cada acesso e apontar scripts ao caminho real. Teste o comportamento de OPcache e PHP-FPM após troca. Evite caches de configuração do Laravel.
- **Espaço** — Reserve espaço para a nova pasta completa, duas cópias de `storage/app`, o dump e um banco novo por tentativa ou ensaio. O download é incremental. A cópia local do banco e dos anexos é integral. O tempo de manutenção cresce com a base. Meça em homologação.
- **Configuração** — Mantenha o banco no `.env` da versão ativa, sem `DB_URL`, sem `DB_DATABASE` definido pelo sistema operacional, sem conexões secundárias e sem cache de configuração. Use `QUEUE_CONNECTION=sync`, armazenamento local e disco público padrão do Filament. O atualizador não acompanha personalizações de código ou arquivos soltos fora de `storage/app`. Os logs antigos continuam na versão original.

Se necessário, configure caminhos absolutos no `.env` após instalar. Use valores próprios do cliente.

```dotenv
GASPAR_PHP=/caminho/para/bin/php
GASPAR_MYSQL_BIN=/caminho/para/mysql/bin
APP_ENV=production
APP_DEBUG=false
```

## 3. Preparação do mantenedor

Execute na raiz do repositório com PHP 8.4, Composer, Git, Bash, ZIP e GitHub CLI autenticado para publicação. O exemplo usa tags ilustrativas. Escolha o commit aprovado pela equipe para a primeira versão. Não distribua a branch de desenvolvimento automaticamente.

```bash
mkdir -p "$HOME/.config/gaspar"
chmod 700 "$HOME/.config/gaspar"
export GASPAR_SIGNING_KEY="$HOME/.config/gaspar/release.secret"
php bin/release.php keygen "$GASPAR_SIGNING_KEY"
```

O comando imprime a **chave pública** em base64 e grava a chave privada fora do repositório. Faça uma cópia protegida da privada. Compartilhe somente a pública e confira sua autenticidade fora do canal da Release. A chave é criada uma vez. Nos próximos terminais repita apenas o `export`. Se a chave for perdida ou comprometida, suspenda as publicações e reconfigure a confiança por procedimento assistido. Não há rotação automática.

Confira o código a distribuir, inclusive os scripts executados pelo Composer. Execute os testes em um checkout confiável.

```bash
composer install
php vendor/bin/phpunit --do-not-cache-result
GASPAR_MYSQL_BIN=/caminho/para/mysql/bin tests/Integration/updates-mysql.sh
```

O teste de integração usa o commit HEAD, cria repositório, tags e chaves descartáveis e inicia um MySQL isolado sem TCP em uma pasta temporária. Requer também `mysqld`, `mysqladmin` e `unzip`. Execute como usuário comum. Ele não usa o banco configurado no projeto.

## 4. Criar e publicar versões

### Primeira versão

Confirme com `git status` e `git log -1` o commit que será publicado. Crie a tag e gere os arquivos localmente.

```bash
git tag -a v1.0.0 -m "Gaspar 1.0.0"
./build.sh v1.0.0
```

Os artefatos ficam em `dist/v1.0.0/`. O ZIP completo contém a pasta `gaspar/` com dependências de produção. `release.json` é o inventário dos arquivos e `manifest.json` identifica os pacotes disponíveis. Cada JSON tem uma assinatura destacada `.sig`. O pacote simples de `./build.sh` sem tag continua disponível, sem o atualizador ativado.

Instale e teste o pacote numa máquina de homologação seguindo a seção 5. **Os próximos comandos enviam a tag e os arquivos ao GitHub**. Execute somente quando a distribuição estiver autorizada.

```bash
git push origin refs/tags/v1.0.0
gh release create v1.0.0 dist/v1.0.0/* --repo gustavosouto02/Gaspar --verify-tag --draft --generate-notes
```

Confira no rascunho do GitHub se estão apenas o ZIP, os JSON e as assinaturas. Revise as notas e publique como versão estável mais recente. O cliente não recebe versões em rascunho ou pré-lançamento pelo botão de verificação.

### Versões posteriores

Guarde os inventários assinados exatos das versões distribuídas. Se mudar de computador, recupere os dois arquivos de cada origem. Pule o download se já os tiver.

```bash
gh release download v1.0.0 --repo gustavosouto02/Gaspar --pattern 'release.*' --dir dist/v1.0.0
```

Depois de aprovar o novo commit e conferir a chave de assinatura, execute o exemplo.

```bash
git tag -a v1.1.0 -m "Gaspar 1.1.0"
./build.sh v1.1.0 dist/v1.0.0
```

O diretório de saída deve ser novo. Para atender clientes que pularam versões, passe cada origem homologada ao build. Exemplo para uma versão de maior impacto, em outro commit já marcado com a tag correspondente.

```bash
GASPAR_BREAKING=1 ./build.sh v2.0.0 dist/v1.0.0 dist/v1.1.0
```

O build cria um pacote completo e um incremental para cada origem indicada. Uma mudança de versão principal também aciona o aviso de incompatibilidade. O build recusa a alteração ou retirada de migrações antigas. Mudanças novas devem ter arquivos de migração novos.

Ensaie com cada versão de origem usando os arquivos locais da seção 7. Depois envie a tag e os anexos com o procedimento da primeira versão, ajustando a tag e a pasta. Nunca recicle uma tag já distribuída. Se a origem não for listada, o cliente deve passar por uma versão intermediária suportada ou aguardar uma nova Release que inclua sua origem.

## 5. Instalar em um cliente novo

1. Obtenha o ZIP completo da Release e a chave pública confirmada com o mantenedor. Confira o SHA-256 do ZIP por um canal de confiança antes de executar o código do primeiro pacote. Os arquivos automáticos “Source code” do GitHub não contêm as dependências montadas.
2. Crie uma pasta privada nova fora da raiz web. Os comandos a seguir supõem execução pelo mesmo usuário técnico do PHP. Substitua caminhos e chave pelos valores reais.

```bash
export GASPAR_ROOT="$HOME/Gaspar"
export GASPAR_PUBLIC_KEY='CHAVE_PUBLICA_CONFIRMADA'
mkdir -m 700 "$GASPAR_ROOT"
mkdir "$GASPAR_ROOT/versions"
unzip /caminho/gaspar-v1.0.0.zip -d "$GASPAR_ROOT/versions"
cd "$GASPAR_ROOT"
php versions/gaspar/bin/prepare.php "$GASPAR_PUBLIC_KEY"
```

3. Aponte o servidor web para `$GASPAR_ROOT/current/public`. Restrinja o acesso ao assistente durante a primeira configuração. Abra o endereço do Gaspar e informe um banco **vazio e exclusivo**. Configure SMTP se necessário. Guarde a senha inicial aleatória e troque-a após o primeiro acesso.
4. Confira `current/.env`, `current/storage/app/installed.txt`, login e um anexo. Atualize o cron diário para usar o caminho absoluto `/caminho/Gaspar/current/artisan app:check-demand-deadlines` com o PHP CLI. Todos os acessos devem passar por `current`.
5. Abra **Administração → Atualizações** como administrador. Confira a versão exibida e o acesso ao GitHub. Instalações versionadas bloqueiam a desinstalação pelo painel e o seed de demonstração.

## 6. Adotar um cliente já instalado

Essa operação é feita uma vez por instalação. Não use o assistente inicial. Suspenda o servidor antigo, tarefas e integrações. Faça backup independente e confirme que consegue restaurar MySQL, `.env`, anexos e a pasta original. Inventarie personalizações e arquivos locais. Teste primeiro em uma cópia de homologação.

Use uma versão de referência compatível com o sistema antigo, com o mesmo conjunto de migrações já aplicado. Execute a preparação da seção 5 até a extração. Substitua o comando `prepare.php` pelo seguinte.

```bash
php versions/gaspar/bin/prepare.php "$GASPAR_PUBLIC_KEY" /caminho/absoluto/gaspar-antigo
```

O comando aceita uma instalação extraída com `.env`, trava e link de armazenamento válidos, sem `.git`. Confere os nomes das migrações, copia configuração e dados locais, valida os arquivos e mantém o banco original nesta primeira adoção. O histórico de nomes sozinho não prova equivalência entre esquemas modificados manualmente. Compare o esquema e teste os fluxos do cliente antes de liberar.

Se a origem não corresponder, mantenha o sistema antigo e prepare uma versão de transição específica. Uma tentativa incompleta deve ser investigada e repetida em pasta nova. Não apague a trava, não edite a tabela `migrations` e não execute `migrate:fresh`. Após validar a adoção, ajuste o servidor web e o cron para `current`. Mantenha a instalação antiga desligada.

## 7. Atualizar pelo painel, terminal ou pacote offline

**Painel.** Entre como administrador e abra **Administração → Atualizações → Verificar atualizações**. Confira a versão, o tamanho do pacote e as notas. Reserve a janela de manutenção e pare gravações externas, incluindo cron e integrações. Para mudanças incompatíveis, faça primeiro um ensaio pelo terminal. Clique em **Atualizar agora**, confirme com sua senha e aguarde. Confira o histórico, a versão, o acesso de um usuário e a leitura de anexos antes de religar as integrações.

**Terminal.** Na raiz que contém o link `current`, consulte, ensaie e aplique. Escolha a tag publicada para a origem do cliente. O ensaio também bloqueia acessos durante a cópia e mantém seus artefatos para inspeção.

```bash
php current/artisan gaspar:update
php current/artisan gaspar:update v1.1.0 --dry-run
php current/artisan gaspar:update v1.1.0 --apply
```

- Adicione `--breaking` para confirmar uma mudança incompatível. Essa confirmação mantém todas as verificações.
- Use `--full` para baixar o ZIP completo em um caminho de atualização homologado. A origem e a assinatura continuam obrigatórias.
- Para aplicar um intermediário, informe a tag explicitamente. O painel consulta apenas a versão estável mais recente.
- Para distribuição offline, transfira ao cliente `manifest.json`, `manifest.sig` e o ZIP incremental correspondente ou o ZIP completo com `--full`. Indique uma pasta local privada.

```bash
php current/artisan gaspar:update v2.0.0 --dry-run --breaking --local=/caminho/pacotes/v2.0.0
php current/artisan gaspar:update v2.0.0 --apply --breaking --local=/caminho/pacotes/v2.0.0
```

Se alguém estiver usando o Gaspar no instante da troca para manutenção, a operação pode recusar a trava exclusiva. Aguarde o encerramento das requisições e repita. Nenhuma tarefa precisa ficar consultando o GitHub em segundo plano.

## 8. O que fazer com mudanças incompatíveis

O atualizador usa uma política conservadora. A restauração do dump precisa funcionar. Todas as tabelas e colunas anteriores precisam continuar presentes. Compara a quantidade de linhas por tabela e busca os valores originais nas colunas antigas, inclusive as permissões. Permite novas entradas na tabela `migrations`. Confere a chave, as configurações, os arquivos de `storage/app`, a existência de administrador ativo e a rota de login. Não testa automaticamente a semântica de todas as regras de negócio.

| Exemplo | Resultado esperado |
|---|---|
| Adicionar coluna opcional, preservar dados e preencher apenas a coluna nova | Aceitável |
| Criar tabela nova e copiar dados mantendo os originais | Aceitável |
| Apagar uma permissão, remover coluna ou editar valor anterior | Bloqueado |
| Inserir registros em uma tabela antiga de negócio | Bloqueado nesta política |
| Refazer todo o esquema e descartar a estrutura antiga | Exige um projeto específico de conversão e validação |

Para mudar um modelo de dados, crie tabelas ou colunas paralelas. Copie os valores, trate ambiguidades, valide quantidades, relacionamentos, acesso efetivo e funcionamento na versão anterior e na nova. Preserve os dados originais. Uma mudança que não caiba nessa política exige um conversor revisionado e critérios específicos antes de ser distribuída. Nunca faça uma migração acessar diretamente o banco anterior ou caminhos externos. O código assinado é confiável e a execução em outro processo não constitui isolamento de segurança contra código malicioso.

## 9. Falhas e recuperação

```text
Gaspar/
  current -> versions/v1.1.0-<id>
  versions/
    gaspar/                   primeira instalação
    v1.1.0-<id>/              código, .env e storage da candidata
  operations/<id>/
    backup.sql                dump do banco anterior
    .env                      configuração anterior
    app/                      cópia de storage/app
  release.pub                 chave pública confiável
  history.jsonl               etapas, versão anterior, destino e id
  access.lock
  update.lock
```

**Falha antes da troca.** O link permanece apontado à versão anterior. Os acessos voltam quando o processo libera a trava. Consulte o histórico, o log em `current/storage/logs` e, se já existir, o log em `versions/<tag>-<id>/storage/logs`. Conserve o identificador da operação. Em caso de interrupção, confirme o destino efetivo de `current` antes de repetir.

```bash
readlink current
tail -n 8 history.jsonl
grep '^DB_DATABASE=' current/.env
```

**Falha depois da troca.** Suspenda acessos, cron e tarefas externas. Preserve ambos os bancos e versões. Compare o banco e os arquivos ativos com a cópia anterior. Se houver qualquer gravação posterior ou dúvida, não reverta o link. Prepare uma versão corretiva e reconcilie os dados. A restauração cega de um backup perderia as gravações recentes.

**Retorno assistido sem gravações posteriores.** Somente com servidor e processos parados e o administrador técnico tendo confirmado que a origem e seu banco permanecem íntegros, use a pasta indicada em `origin` no histórico. Exemplo de retorno à primeira versão.

```bash
php -r '$base = realpath("versions/gaspar"); if (!$base || !is_file("$base/.managed") || !is_file("$base/.env") || !is_link("current") || !symlink($base, "return-link") || !rename("return-link", "current")) exit(1);'
readlink current
```

Teste a aplicação e os anexos antes de restabelecer acessos. O retorno manual não reconcilia dados nem restaura dumps. Se precisar recuperar o dump, restaure-o primeiro em outro banco vazio, confira a versão compatível e valide os dados antes de qualquer troca.

**Retenção.** Guarde backups também fora da máquina, com acesso restrito e proteção adequada. A pasta `operations` contém credenciais e informações do cliente. Cada tentativa pode deixar uma pasta e um esquema `gaspar_<id>`. Não existe exclusão automática. Antes de qualquer limpeza, identifique o banco efetivo no `.env` de cada versão, confira `current`, as cópias externas testadas e a política do cliente. Atualize o agendamento de backups do cliente para acompanhar o banco que está ativo.

## 10. Checklist antes da primeira entrega

- [ ] Aprovar a versão de referência e conferir se o cliente usa ambiente compatível.
- [ ] Gerar a chave privada real, registrar a pública fora da Release e testar a recuperação da chave.
- [ ] Ensaiar com uma cópia de homologação dos dados, incluindo anexos, permissões e integrações específicas.
- [ ] Testar uma Release em homologação e verificar o download pelo painel, inclusive limites de rede e tempo.
- [ ] Registrar duração da manutenção, espaço consumido, credenciais operacionais e responsável pela recuperação.
- [ ] Somente então liberar a versão estável para os clientes.
