# Atualizações do Gaspar pelo GitHub

## Hospedagem compartilhada com uma instalação existente

Use o [guia do cPanel](../HOSTGATOR.html) do ZIP completo assinado a partir da v1.0.1. A versão v1.0.0 avulsa não ganha o assistente apenas com o .env. O primeiro pacote precisa vir de fonte confiável. A chave pública incluída nele é usada nas próximas atualizações. O painel consulta o GitHub somente a pedido do administrador.

- A raiz de entrada deve ser exclusiva do Gaspar e usar HTTPS, com reescrita do Apache. Aponte para a pasta `public` ou use os dois arquivos de `entrada-cpanel` em uma raiz vazia dentro de `public_html`. Neste segundo caso use exatamente `~/gaspar-novo/gaspar` como pasta privada. O assistente não cobre URLs com subpasta.
- Ambiente de teste com PHP 8.4, MySQL 8.4, InnoDB e arquivos locais. Use as extensões do Laravel, pdo_mysql, sodium, zip, fileinfo, permissões de escrita, flock, rename e HTTPS de saída para o GitHub. O modo web dispensa links simbólicos, executáveis MySQL, criação de banco por SQL e processos externos. Confirme limites de tempo e espaço no provedor, inclusive quantidade de arquivos.
- Mantenha `APP_ENV=production`, `APP_DEBUG=false`, `QUEUE_CONNECTION=sync`, `FILESYSTEM_DISK=local`, o disco público do Filament, o APP_KEY e a configuração MySQL originais, sem DB_URL ou cache de configuração. Copie todo o conteúdo de storage/app, incluindo installed.txt, enquanto os acessos e tarefas estiverem suspensos. A comparação valida os arquivos recebidos. O sistema não consegue detectar anexos que ficaram apenas na instalação antiga.
- O assistente exige a senha definitiva de um administrador ativo. O banco precisa ser exclusivo do Gaspar, sem objetos externos. Sem migrações pendentes o sistema mantém o mesmo banco. Havendo migrações, adicione o usuário a outro banco vazio no mesmo servidor com todos os privilégios nesse banco. As migrações rodam sobre a cópia. Se a comparação falhar, conserve o banco auxiliar para diagnóstico e use outro vazio na próxima tentativa.
- A entrada inicial e a pasta privada `.gaspar` devem permanecer juntas. O arquivo `.gaspar/active` identifica a versão ativa, `initial` na raiz ou o identificador sob `.gaspar/versions`. Cada versão tem seu próprio .env e storage/app. Ao fazer backup, inclua a pasta inteira e o banco indicado pelo .env ativo. As operações guardam SQL, configurações e anexos em `.gaspar/operations`. Confira o espaço antes de cada atualização. Nunca exponha essa pasta. Não há limpeza automática.
- Para recuperar uma falha, suspenda acessos e confira o histórico e a versão ativa antes de tomar qualquer ação. Se necessário, restaure um conjunto consistente de banco, arquivos e configuração com apoio técnico. Preserve os registros recebidos após a troca. Não execute o instalador de banco vazio.

O teste de integração da seção 3 também simula esse modo, com HTTP local, sem shell no PHP, incluindo restauração de backup, rejeição de banco ocupado e de migração destrutiva.

### Fluxo manual a partir da v1.0.2

- A entrada da v1.0.1 continua usando o fluxo antigo para a primeira troca. A partir da nova versão o arquivo `bootstrap/access.php` da versão ativa recebe os pedidos do navegador. Não há agendador, processo em segundo plano ou variável nova no .env. Verificar atualizações e executar diagnóstico são ações manuais.
- O painel verifica os manifestos assinados. Se o pacote mais recente não incluir a versão instalada, segue as origens assinadas de até 20 manifestos até encontrar uma etapa compatível. A cada troca o administrador confirma a senha e verifica novamente. Uma assinatura inválida ou um inventário divergente interrompe o processo.
- O navegador guarda uma autorização temporária na aba. A pasta privada registra a etapa e o último lote concluído em `.gaspar/work.json`. Fechar a aba interrompe os pedidos. Durante a cópia e as validações o Gaspar bloqueia novas requisições da aplicação, inclusive Artisan pela entrada principal. A manutenção expira após três minutos de inatividade. Mantenha integrações externas pausadas. Com o prazo vencido consulte a versão ativa antes de recomeçar.
- O backup processa até mil registros por consulta nas tabelas com chave primária. Tabelas sem chave são lidas integralmente. Downloads, migrações, comparações individuais e arquivos grandes ainda podem exceder os limites do provedor. Uma escrita SQL interrompida não é repetida sobre um banco parcial. Mantenha essa cópia para diagnóstico. Nenhum banco é apagado.
- A opção de compactar exige confirmação. Só considera versões ativadas já substituídas com indicação confiável da anterior. Conserva a entrada inicial, a ativa e a anterior. Guarda blocos das dependências assinadas em `.gaspar/operations/<id>/vendor-*.zip`, verifica cada conteúdo e só então libera os arquivos idênticos em `vendor`. Uma versão com `.archived` precisa de restauração das dependências antes de qualquer uso técnico. Configurações, dados, anexos, backups e arquivos personalizados ficam fora da compactação.
- O teste local cobre o fluxo com PHP 8.4 e MySQL 8.4. Para testar MySQL 8.0, use os executáveis dessa versão no ensaio da seção 3 em ambiente separado. Os clientes de terminal usam um caminho privado inexistente para isolar configurações de login sem depender da opção --no-login-paths.

## Instalações gerenciadas com terminal

As instruções de implantação com link `current` e utilitários de linha de comando abaixo são para servidores administrados com acesso ao terminal. As regras de publicação no GitHub valem para os dois modos.

**Objetivo** — O mantenedor publica uma versão assinada. O administrador de cada cliente escolhe quando aplicar. O Gaspar testa a atualização em outra pasta e em outro banco MySQL local. Só depois da validação o link `current` passa a apontar para a candidata. O cliente continua com o banco anterior e uma cópia dos anexos.

## 1. Quem faz o quê

| Momento | Responsável | Ação |
|---|---|---|
| Antes da primeira distribuição | Mantenedor | Validar o ambiente, proteger a chave privada e distribuir a chave pública por canal confiável. |
| A cada versão | GitHub Actions | Testar, calcular a versão, assinar os pacotes e publicar a tag e a Release após entrada na main. |
| Uma vez por cliente | Responsável técnico | Preparar PHP, MySQL, permissões, pasta e servidor web. Escolher instalação nova ou adoção. |
| Ao atualizar | Administrador | Suspender integrações que escrevem no banco, verificar a versão e confirmar. Acompanhar o histórico e testar o acesso. |
| Em cada execução | Gaspar | Verificar assinatura, origem, hashes e versão. Baixar arquivos novos e alterados, montar a pasta, bloquear acessos, fazer backup, restaurar em outro banco, migrar, validar e ativar. |
| Periodicamente | Responsável técnico | Conferir espaço, restaurabilidade dos backups e política de retenção. O sistema preserva as cópias. |

A publicação ocorre no repositório público `gustavosouto02/Gaspar`. Não é preciso manter outro servidor, cadastrar token no cliente nem instalar Git ou Composer no cliente. O recurso de consulta usa a [API de Releases](https://docs.github.com/en/rest/releases/releases#get-the-latest-release) e o download usa os anexos da Release. Nenhuma informação de negócio é enviada ao GitHub pelo atualizador. O modo offline está na seção 7.

## 2. Requisitos de implantação

- **Ambiente homologado para o ensaio** — macOS, PHP 8.4 e MySQL Community 8.4 local. O mecanismo usa sistema de arquivos POSIX, links simbólicos, `flock` e troca de link por `rename` no mesmo volume. Testar o Linux pretendido antes da distribuição. Windows nativo, MariaDB e hospedagens que bloqueiam processos ou links ficam fora desta primeira versão.
- **HostGator e cPanel sem SSH** — A preparação e as atualizações pelo navegador seguem o guia [HOSTGATOR.html](../HOSTGATOR.html). Foram verificadas pelo Diagnóstico em hospedagem compartilhada com PHP 8.3 e MySQL 5.7, sem SSH nem cron para atualizar. Os avisos de prazo continuam exigindo o cron diário. O `artisan` da pasta privada escolhe a versão ativa, então o caminho do cron não muda entre versões.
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

1. Antes do primeiro merge, confira as permissões do GitHub Actions. O fluxo precisa de leitura para testes e de `contents: write` no job de publicação. Autorize as ações listadas em [release.yml](../.github/workflows/release.yml). Proteja a `main` e exija revisão das mudanças nos workflows, no empacotamento e no código de assinatura. Restrinja acesso de escrita a pessoas confiáveis. Outros workflows autorizados no repositório também podem solicitar um segredo do repositório.
2. Mantenha uma única chave de produção. A pública está em [release.pub](../.github/release.pub). Distribua-a aos clientes por canal confiável e guarde uma cópia protegida da privada fora do computador. O segredo do Actions `GASPAR_SIGNING_KEY` contém o **conteúdo** do arquivo privado. Para restaurar o mesmo segredo a partir de uma cópia confiável, confira primeiro a pública e use o GitHub CLI autenticado.

```bash
cmp "$HOME/.config/gaspar/release.pub" .github/release.pub &&
  gh secret set GASPAR_SIGNING_KEY --repo gustavosouto02/Gaspar < "$HOME/.config/gaspar/release.secret"
```

3. Não gere outra chave a cada versão. A automação confere as assinaturas com a pública registrada. Em caso de perda ou comprometimento, suspenda a distribuição e planeje a troca assistida da chave nos clientes. Nunca coloque a privada no Git, no ZIP ou na máquina do cliente.
4. Teste o código em uma cópia de confiança com PHP 8.4. Antes de integrar mudanças de banco, valide também uma cópia representativa dos dados do cliente.

```bash
composer install
php vendor/bin/phpunit --do-not-cache-result
python3 -B .github/scripts/test_release.py
node tests/Integration/browser-progress.mjs
GASPAR_MYSQL_BIN=/caminho/para/mysql/bin tests/Integration/updates-mysql.sh
```

O último teste requer também curl e a possibilidade de abrir uma porta HTTP local. Ele usa o commit HEAD, cria repositório, tags e chaves descartáveis e inicia um MySQL isolado sem TCP. Requer também `mysqld`, `mysqladmin` e `unzip`. Execute como usuário comum. Esse ensaio é local e não usa o banco configurado no projeto.

## 4. Publicação automática

**Antes de mesclar**, confira o resultado do PR em Actions. O workflow testa o código, monta o pacote de produção e simula a primeira assinatura com uma chave descartável. Essa etapa não publica nada. Para reproduzir o ensaio em um clone novo, sem pastas `prepared` e `dist`, execute os comandos abaixo.

```bash
export GITHUB_EVENT_NAME=pull_request GITHUB_SHA="$(git rev-parse HEAD)"
bash .github/scripts/build.sh
python3 .github/scripts/publish.py --preview
```

**Ao entrar na main**, cada commit da linha principal com o workflow recebe uma tag e uma Release pública após a aprovação dos testes e das verificações. O primeiro merge já pode publicar. Um merge normal ou um squash gera uma versão. Vários commits diretos no mesmo push são processados em ordem. Os testes de todo o lote terminam antes de começar a publicação. O fluxo não requer servidor adicional, token pessoal ou execução manual de `build.sh`.

| Mensagem do commit que chega à main | Próxima versão |
|---|---|
| Primeira publicação | `v1.0.0` |
| Sem marcador | `v1.2.9` passa a `v1.2.10` |
| Inclui `[release:minor]` | `v1.2.9` passa a `v1.3.0` |
| Inclui `[release:major]` ou `BREAKING CHANGE:` | `v1.2.9` passa a `v2.0.0` com aviso de incompatibilidade |

Use o marcador na mensagem final do merge ou squash. A versão principal tem prioridade. O aviso nunca autoriza perda de dados. O build recusa alterações ou remoções de migrações presentes nas origens verificadas. Crie migrações novas para mudar o esquema.

Cada Release inclui o pacote completo `gaspar-vX.Y.Z.zip`, o inventário `release.json`, o manifesto `manifest.json`, as duas assinaturas `.sig` e um ZIP incremental para cada uma das cinco versões estáveis anteriores disponíveis. O fluxo verifica os inventários anteriores, as assinaturas novas e os hashes dos pacotes. Preserve as Releases e seus anexos. Clientes mais antigos precisam passar por versões intermediárias compatíveis conforme a seção 7. A publicação por si só não altera as instalações dos clientes.

**Falhas.** Confira os logs em Actions. Corrija problemas de configuração e repita a execução original. Um commit já coberto pela última Release é ignorado. Se houver uma tag reservada ou um rascunho incompleto, confira o commit e os anexos antes de intervir. Nunca reutilize uma tag distribuída. Para erros de código, envie uma correção revisada. Para retomar somente a ponta atual, use **Actions → Gaspar • testar e publicar → Run workflow** na `main`. Essa opção também publica de verdade. Não a use como ensaio.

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
5. Abra **Administração → Atualizações** como administrador. Confira a versão exibida e o acesso ao GitHub. Instalações versionadas com link `current` bloqueiam a desinstalação pelo painel e o seed de demonstração. A instalação pelo navegador, descrita na seção 5-A, pode ser removida por completo pelo painel.

## 5-A. Instalar do zero e desinstalar pelo navegador

Para um servidor sem Gaspar anterior e sem terminal, use o mesmo ZIP completo da Release. O fluxo é o do assistente de hoje: extrair, apontar o endereço para `public` e abrir a URL.

1. Extraia `gaspar-vX.Y.Z.zip` numa pasta privada fora da raiz web, por exemplo `gaspar-novo`. Deve existir `gaspar-novo/gaspar/artisan`.
2. Aponte o endereço para `gaspar-novo/gaspar/public`. Crie no cPanel um banco MySQL vazio e um usuário com todos os privilégios nele.
3. Abra o endereço. Um pacote recém-extraído, sem `.env` copiado de outra instalação nem `storage/app/installed.txt`, abre o assistente `/instalar`: banco, e-mail SMTP e administrador `admin@gaspar.com` com senha aleatória, mostrada uma vez.
4. Ao concluir, a instalação é registrada como a versão `initial`, com `.managed` igual a `browser` e uma linha "Instalação nova" no histórico. É o mesmo estado de uma instalação adotada. **Administração → Atualizações** já funciona, e o assistente não cria `public/storage`, porque os anexos saem da entrada.

Se o assistente terminar mas o registro final falhar, o próximo acesso o completa sozinho. Dados copiados de outra instalação (`.env` com `storage/app/installed.txt`) levam à tela de adoção da seção 6, nunca ao assistente. Um banco que já tem tabelas é sempre recusado.

**Desinstalação.** O botão **Desinstalar sistema** do Painel de Controle, com as três confirmações e a senha, remove tudo o que o Gaspar guardou no servidor:

- A pasta inteira da instalação, inclusive `.gaspar`, as versões anteriores e o `backup.sql` de cada atualização.
- Os ZIPs `gaspar.zip` e `gaspar-vX.Y.Z.zip` ao lado da pasta e a pasta de apoio, como `gaspar-novo`, se ficar vazia.
- Os arquivos `index.php` e `.htaccess` copiados de `entrada-cpanel` para a pasta pública, somente se forem idênticos aos do pacote. Se diferirem, ficam e a tela final avisa.
- O conteúdo de todos os bancos citados por algum `.env` da instalação, das versões e das operações. O sistema tenta `DROP DATABASE` e, se o usuário MySQL não puder, apaga tabelas, views, rotinas e eventos.

A operação é recusada se o alvo não for a raiz de uma instalação assinada, se for a pasta pessoal da conta ou uma pasta pública, ou se houver uma atualização em andamento. Faltam sempre os passos que só o cPanel faz: apagar os bancos vazios e o usuário MySQL, remover o cron e ajustar a raiz do domínio.

Para ler o manual dentro do painel, abra `/admin/leiame` como administrador (Administração → Sistema). O menu Sistema reúne as abas Manual (com o guia do cPanel), E-mail e Atualizações, cada uma no seu endereço.

Para provar o fluxo com um MySQL efêmero, rode `GASPAR_MYSQL_BIN=/caminho/para/mysql/bin tests/Integration/fresh-install-mysql.sh`. Ele constrói duas versões, instala pela URL, atualiza com migration pelo navegador e desinstala.

## 6. Adotar um cliente já instalado

**Primeira versão pública.** Esta versão altera a matriz de permissões. Regras antigas específicas por papel e regras genéricas duplicadas permanecem no banco, fora da matriz ativa. Prevalece a regra genérica mais recente para participantes. Revise as permissões de participantes e leitores, principalmente campos antes ocultos por papel, antes de devolver o acesso aos usuários. Valide as permissões em todas as versões do processo. A primeira adoção exige o mesmo histórico de migrações. Clientes anteriores a essas mudanças precisam de uma transição assistida em cópia da instalação.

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
- [ ] Conferir o segredo do Actions, a chave pública e o backup da privada. Revisar permissões de escrita e proteção da main.
- [ ] Ensaiar com uma cópia de homologação dos dados, incluindo anexos, permissões e integrações específicas.
- [ ] Testar uma Release em homologação e verificar o download pelo painel, inclusive limites de rede e tempo.
- [ ] Registrar duração da manutenção, espaço consumido, credenciais operacionais e responsável pela recuperação.
- [ ] Autorizar a instalação nos clientes após a homologação.
