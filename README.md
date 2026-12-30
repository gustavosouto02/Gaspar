# GASPAR — Plataforma Institucional de Gestão por Processos

> Sistema institucional de BPM (*Business Process Management*) e Central de Demandas, desenvolvido para gestão, automação, padronização, rastreabilidade e parametrização dinâmica de fluxos de trabalho baseado em uma arquitetura orientada a metadados (*Metadata-Driven Architecture*).

**Já usa o Gaspar na HostGator?** Siga o [guia do cPanel](HOSTGATOR.html) incluído no ZIP oficial. Mantenha o banco, a pasta anterior, o arquivo .env e os anexos.

**Servidor novo, sem terminal?** Extraia o ZIP oficial da Release, aponte o endereço para `gaspar/public` e abra a URL: o assistente instala e o sistema já nasce pronto para atualizar pelo painel. O botão **Desinstalar sistema** remove tudo, inclusive versões e backups. Veja a [seção 5-A](docs/atualizacoes.md).

---

## 🚀 Visão Geral e Arquitetura

O **Gaspar** foi concebido para eliminar a necessidade de alterações manuais no código ou no banco de dados relacional sempre que uma nova demanda institucional ou processo necessitar de novos formulários, campos ou fluxos.

- **Framework**: Laravel 12 + FilamentPHP v3
- **Chaves Primárias**: UUID versão 7 (`Str::uuid7()`) em todas as entidades, ordenáveis cronologicamente por padrão.
- **Engine Dinâmica**: Metadados configuráveis em tempo de execução (`custom_entities`, `custom_fields`, `demand_field_values`).
- **Banco de Dados**: MySQL 8+ com suporte a JSON nativo.
- **Frontend / UI**: FilamentPHP com Livewire 3 e estilizações customizadas.

---

## ✨ Funcionalidades do Sistema

### 1. Engine Dinâmica de Processos e Campos
- **Processos Customizados**: Criação e edição de processos com finalidade, prazos de SLA e associação a macroprocessos.
- **Sigla do Macroprocesso**: Exibição automática e padronizada da sigla do macroprocesso antes do nome do processo (`SIGLA - Nome do Processo`) em todas as tabelas, formulários e relatórios.
- **Campos Dinâmicos Reutilizáveis**: Suporte aos tipos `TEXT`, `TEXTAREA`, `NUMBER`, `DATE`, `DATETIME`, `SELECT`, `CHECKBOX`, `RADIO`, `FILE`.
- **Campos Customizados em Cadastros Permanentes**: Usuários, Clientes, Projetos, Fornecedores e Macroprocessos aceitam novos campos personalizados, mantendo os campos nativos do sistema protegidos contra exclusão ou alteração indevida.

### 2. Workflow, Situações e Transições
- **Papéis de Processo (`process_roles`)**: Definição de papéis estáticos (ex: *Aprovador*, *Financeiro*, *Técnico*) e vinculação de usuários aos papéis em cada processo (`process_members`).
- **Matriz de Transição de Situações**: Configuração de quais situações podem transicionar para outras, quais papéis têm autorização para disparar a ação e auto-atribuição dinâmica do responsável na demanda.
- **Devolução Retroativa**: Ação inteligente para retornar a demanda à situação anterior, reatribuindo automaticamente ao executor anterior com base no histórico de auditoria.

### 3. Central de Gestão de Demandas
- **Busca Global Avançada**: Localização inteligente de demandas por ID curto ou completo (com ou sem `#`), título, descrição, processo, sigla do macroprocesso, situação, cliente, projeto, responsáveis, **nomes de campos customizados** (ex: pesquisar *"Destino"*) e **valores preenchidos nos campos dinâmicos** (ex: pesquisar *"São Paulo"*).
- **Busca em Cadastros Permanentes**: Usuários, Clientes, Projetos, Fornecedores e Macroprocessos também realizam busca completa em seus campos customizados adicionais (`custom_data`).
- **Controle de SLA**: Definição automática de prazo limite de atendimento com base nas horas cadastradas no processo.
- **Linha do Tempo e Relatos de Tratamento**: Registro contínuo de observações, tratamentos e interações com layout escuro responsivo e tipografia otimizada.
- **Subdemandas**: Abertura de subdemandas filhas com trava de encerramento da demanda-mãe enquanto houver subdemandas em andamento.
- **Pesquisa de Satisfação**: Avaliação de 1 a 5 estrelas e comentário após a conclusão do atendimento.
- **Exportação Completa em PDF**: Emissão de relatório em PDF de alta qualidade contendo todas as informações da demanda: identificação, datas e SLA, solicitante, responsáveis, descrição, formulário dinâmico de campos customizados, histórico completo de tramitação ("por quem passou"), relatos de tratamento, subdemandas e avaliação. Pode ser aberto no navegador ou baixado diretamente na máquina.

### 4. Sistema de Notificações por E-mail
- **Qualquer provedor SMTP**: cPanel/HostGator, Titan, Gmail e serviços transacionais, com autenticação por usuário e senha.
- **Link Direto**: Todos os e-mails contêm botão de ação e **link direto** no corpo do e-mail para abrir e visualizar a demanda no sistema.
- **Disparos em Tempo Real**:
  - Ao criar e enviar uma demanda para atendimento (notifica solicitante e responsável atribuído).
  - Ao transicionar ou devolver a situação da demanda.
  - Ao registrar novos comentários/relatos de tratamento (notifica a outra parte envolvida).
  - Ao encerrar a demanda (envia pesquisa de satisfação ao solicitante).
- **Alertas Automatizados de SLA**:
  - **1 dia antes de vencer**: Alerta preventivo com contagem regressiva.
  - **No dia do vencimento**: Alerta de urgência para priorização do atendimento.
  - **Diariamente após vencida**: Lembrete diário contendo a contagem de dias em atraso.
  - **Proteção Antiduplicação**: Controle diário via `last_deadline_alert_date` para garantir que cada demanda receba no máximo 1 alerta por dia.

### 5. Relatórios e Indicadores
- **Relatório de Demandas com Consulta Manual**: Botão "Consultar" para execução sob demanda, evitando lentidão ao carregar grandes massas de dados.
- **Relatórios Salvos**: Armazenamento de configurações de filtros frequentes.
- **Dashboards Operacionais**: Widgets com gráficos de SLA, distribuição por processo e resumo de pendências individuais.

### 6. Auditoria Completa (*Activity Log*)
- Rastreamento estruturado de eventos (`created`, `updated`, `deleted`, `transition`) com captura de valores anteriores e novos em formato JSON, IP do usuário e User-Agent.

### 7. Instalador e Utilitários de Hospedagem
- Rota guiada para instalação (`/instalar`) em hospedagens cPanel/HostGator; em instalações simples, a desinstalação é feita pelo botão **Desinstalar sistema** no Painel de Controle (somente administrador, com três confirmações e senha).
- **Alertas de prazo**: um cron diário às 8h de Brasília envia os avisos. A rota `/trigger-deadlines` (administrador logado) força o reenvio.
- **Configuração de E-mail** no menu Administração, com envio de teste e a resposta do servidor em caso de erro.

---

## 📋 Pré-requisitos

Para executar o projeto localmente ou em servidor:

- **PHP** 8.3, 8.4 ou 8.5 conforme o lock atual (testado em 8.4)
- **Extensões PHP obrigatórias**:
  - `pdo_mysql`, `mbstring`, `openssl`, `curl`, `json`, `fileinfo`, `xml`, `zip`
- **Composer** >= 2.5
- **Node.js** >= 18.x e **NPM**
- **MySQL** >= 8.0 ou **MariaDB** >= 10.5

---

## 📦 Instalação e Implantação no Servidor (Produção)

Para distribuir versões atualizáveis pelo GitHub, siga o [guia de instalação versionada e atualizações](docs/atualizacoes.md). O pacote simples e o checkout de desenvolvimento abaixo não ativam esse mecanismo.

### Método A: Deploy com `build.sh` (Hospedagem HostGator / cPanel — Sem SSH)

> **Dois pacotes, o mesmo assistente.** O **ZIP assinado** `gaspar-vX.Y.Z.zip` (página de Releases do GitHub) instala pelo navegador e depois **atualiza e desinstala pelo painel**, sem terminal: extraia numa pasta privada, aponte o domínio para `gaspar/public`, crie um banco MySQL vazio e abra a URL. O `gaspar.zip` simples gerado abaixo instala pelo mesmo assistente, mas não recebe atualizações pelo painel. O passo a passo completo, com atualização e desinstalação, está no [LEIAME.html](LEIAME.html) incluído no pacote.

Este método gera um pacote `.zip` completo, limpo e pré-compilado (já contendo as dependências de produção na pasta `vendor/` e sem arquivos desnecessários de desenvolvimento).

#### 1. Gerar o Pacote na Máquina de Desenvolvimento
Na raiz do projeto no seu computador, execute o script de build:
```bash
./build.sh
```
O script executará automaticamente:
1. Exportação do código rastreado pelo Git (ignora `.env`, arquivos temporários e caches).
2. Instalação das dependências do Composer otimizadas para produção (`composer install --no-dev --optimize-autoloader`).
3. Limpeza de caches e criação da estrutura de pastas em `storage/`.
4. Geração do arquivo **`gaspar.zip`** na raiz do projeto.

#### 2. Enviar para o Servidor (HostGator / cPanel)
1. Acesse o **cPanel** da sua hospedagem e abra o **Gerenciador de Arquivos**.
2. Escolha uma pasta nova, fora da raiz pública do site.
3. Faça o upload do arquivo `gaspar.zip`.
4. Clique com o botão direito no arquivo e selecione **Extrair (Extract)**.
5. Configure a raiz web do domínio ou subdomínio para `gaspar/public/`. Mantenha os demais arquivos privados.

#### 3. Configurar Permissões de Escrita
No cPanel (ou via FTP), permita ao servidor web criar o `.env` e a trava `.managed-installed` na raiz privada, além de escrever nos diretórios de cache e logs.
- Permissão **775** (ou 755) recursiva nas pastas:
  - `storage/`
  - `bootstrap/cache/`

#### 4. Assistente de Instalação Web (Primeiro Acesso)
1. Abra o navegador e acesse a URL do seu domínio ou subdomínio (ex: `https://gaspar.seusite.com.br`).
2. O sistema detectará automaticamente que é a primeira instalação e redirecionará para a tela **`/instalar`**.
3. Preencha as credenciais do **Banco de Dados MySQL**:
   - **Host do Banco:** geralmente `localhost`
   - **Porta:** padrão `3306`
   - **Nome do Banco:** criado previamente no cPanel (ex: `usuario_gaspar`)
   - **Usuário e Senha do Banco**
4. Configure o **Provedor de E-mail (SMTP)** com os dados do seu provedor (qualquer um):
   - **Servidor e porta:** normalmente `587` ou `465`; a segurança pode ficar em *Automática*
   - **Usuário e senha SMTP**
   - **E-mail do Remetente:** opcional; necessário quando o usuário não é um e-mail (ex: `apikey`)
   - O servidor pode ficar em branco e ser preenchido depois em **Administração → Configuração de E-mail**
5. Clique em **Instalar Gaspar**.
> Use banco vazio e exclusivo. Guarde a senha aleatória exibida ao concluir. O assistente criará automaticamente o arquivo `.env` de produção com todas as configurações de banco e e-mail (sem necessidade de editar o `.env` manualmente), executará todas as migrações e criará a trava de segurança `installed.txt`.

#### 5. Recomendações e Teste de E-mail (SMTP)

| Provedor | Servidor SMTP | Porta | Criptografia | Observações |
|---|---|---|---|---|
| **Titan Mail** | `smtp.titan.email` | `465` | `SSL` | Usar e-mail completo e senha do Titan |
| **cPanel Padrão / Webmail** | `mail.seudominio.com.br` | `465` ou `587` | `SSL` ou `TLS` | Exige certificado SSL ativo no domínio |
| **Gmail / Google Workspace** | `smtp.gmail.com` | `587` | `TLS` | Requer gerar **Senha de App** de 16 dígitos no Google |

> **✉️ Testando o envio:** em **Administração → Configuração de E-mail**, clique em *Enviar e-mail de teste*. Se o provedor recusar, a resposta dele aparece na tela.

##### Alertas de prazo (cron diário)
Crie no cPanel **um** cron diário para as **8h de Brasília**. O cPanel usa o horário do servidor: se ele estiver em UTC, use `0 11 * * *`.

```
0 8 * * * php /caminho/do/gaspar/artisan app:check-demand-deadlines
```

#### 6. Atualização de uma instalação existente

O administrador usa **Administração → Atualizações** (Verificar atualizações → Atualizar agora, com a senha). A rota antiga `POST /update-system` retorna 410. Nunca extraia o ZIP por cima de uma instalação nem use o assistente para atualizar.

- **Sem migration:** a versão nova usa o mesmo banco. Basta confirmar e acompanhar até **Versão ativada**.
- **Com migration:** o painel pede um **banco MySQL vazio novo** (mesmo usuário, todos os privilégios). As migrations rodam numa cópia e são conferidas antes da troca. O banco anterior permanece como backup, e o novo passa a ser o do sistema. Ajuste o backup agendado e só apague o antigo depois de validar.
- Antes de atualizar, confira o diagnóstico, o espaço e o limite de arquivos, e faça seu backup. A preparação inicial de quem já tem o sistema está em [docs/atualizacoes.md](docs/atualizacoes.md).

#### 7. Desinstalação

**Painel de Controle → Desinstalar sistema**, com três confirmações e a senha do administrador. Em instalações pelo navegador remove a pasta inteira (incluindo `.gaspar`, versões anteriores e backups), os ZIPs ao lado, os arquivos de entrada em `public_html` quando idênticos aos do pacote e o conteúdo de **todos** os bancos usados. Depois, só o cPanel pode apagar os bancos vazios e o usuário, remover o cron e ajustar o domínio. A operação é recusada durante uma atualização.

---

### Método B: Instalação Manual com Terminal / SSH (VPS ou Servidor Local)

Para ambientes com acesso direto via SSH ou máquina local:

#### 1. Clonar o Repositório
```bash
git clone https://github.com/gustavosouto02/Gaspar.git
cd Gaspar
```

#### 2. Instalar Dependências do PHP
```bash
composer install
```

#### 3. Instalar Dependências do Frontend
```bash
npm install
npm run build
```

#### 4. Configurar as Variáveis de Ambiente
Copie o arquivo de exemplo e configure sua conexão de banco e e-mail:
```bash
cp .env.example .env
```

Abra o `.env` e configure o banco de dados e as credenciais de e-mail:
```env
APP_NAME=Gaspar
APP_ENV=local
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=gaspar
DB_USERNAME=root
DB_PASSWORD=

# Configuração SMTP (qualquer provedor)
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=mail.seu-dominio.com.br
MAIL_PORT=587
MAIL_USERNAME=no-reply@seu-dominio.com.br
MAIL_PASSWORD=SuaSenhaAqui
MAIL_FROM_ADDRESS=no-reply@seu-dominio.com.br
MAIL_FROM_NAME="Sistema Gaspar"
```

#### 5. Gerar a Chave da Aplicação
```bash
php artisan key:generate
```

#### 6. Executar Migrações e Dados Iniciais
```bash
php artisan migrate --seed
```

#### 7. Criar Link Simbólico do Storage
```bash
php artisan storage:link
```

#### 8. Iniciar o Servidor de Desenvolvimento
```bash
php artisan serve
```
Acesse no navegador: **`http://localhost:8000/admin`**

---

## 🛠️ Comandos Artisan Essenciais

| Comando | Descrição |
|---|---|
| `php artisan app:check-demand-deadlines` | Executa a verificação de prazos (1 dia antes, no dia e diariamente para vencidas) |
| `php artisan app:check-demand-deadlines --force` | Força a reemissão de alertas ignorando o envio diário prévio |
| `php artisan schedule:work` | Inicia o agendador do Laravel em ambiente de desenvolvimento |
| `php artisan optimize:clear` | Limpa todos os caches compilados (config, rotas, views, eventos) |
| `php artisan config:clear` | Limpa o cache exclusivo das configurações do `.env` |
| `php artisan migrate:status` | Exibe o status de execução de todas as migrations |
| `./build.sh` | Gera o pacote limpo `gaspar.zip` para deploy em produção |

---


## 📂 Estrutura de Diretórios

```txt
Gaspar/
├── app/
│   ├── Concerns/               # Traits (HasCustomFields, LogsActivity)
│   ├── Console/Commands/       # Comandos CLI (CheckDemandDeadlines)
│   ├── Enums/                  # Enumeradores tipados (Roles, Status, Prioridades, Cores)
│   ├── Filament/               # Recursos, páginas e widgets do painel Filament
│   │   ├── Resources/          # CRUDs e regras de negócio
│   │   ├── Pages/              # Páginas customizadas (Relatórios de Demandas)
│   │   └── Widgets/            # Cards e gráficos analíticos
│   ├── Models/                 # Modelos Eloquent mapeando o banco MySQL com UUID7
│   ├── Notifications/          # Classes de e-mail (Atividade, Prazos SLA, Satisfação)
│   └── Policies/               # Políticas de autorização e controle de acesso
├── database/
│   ├── migrations/             # Migrações com estrutura das tabelas fixas e relacionais
│   └── seeders/                # Populadores de dados padrão do sistema
├── public/                     # Ponto de entrada web público do servidor
├── resources/views/            # Componentes Blade e páginas do instalador
├── routes/
│   ├── console.php             # Agendamentos de tarefas CLI
│   └── web.php                 # Rotas do instalador, redirecionamentos e triggers web
└── build.sh                    # Script automatizado para geração do pacote de produção
```
