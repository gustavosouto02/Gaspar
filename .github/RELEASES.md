# Publicação do Gaspar

## Ativar a automação

1. Integre o atualizador à `develop` e promova essa versão testada para a `main`. O atualizador fornece o empacotador `bin/release.php`, o script de build e a verificação das assinaturas.
2. Atualize o PR de automação com a nova base e confira o ensaio de assinatura no GitHub Actions. Enquanto a base e o PR estiverem ambos sem o atualizador, o fluxo do PR executa os testes e emite um aviso. **O ensaio de assinatura precisa passar antes do primeiro merge de publicação.** Uma instalação parcial ou a remoção do atualizador interrompe o fluxo.
3. Confira o segredo de repositório `GASPAR_SIGNING_KEY` e a [chave pública](release.pub). O segredo contém o texto em base64 da chave privada. Mantenha a privada fora do repositório e das instalações dos clientes. Restrinja o acesso de escrita e revise com cuidado as alterações nos workflows e no código de assinatura.
4. Faça um merge normal ou squash do PR de automação na `main`. O primeiro merge com o atualizador presente já pode publicar a versão pública `v1.0.0`.

## Operação

- PRs para a `main` executam testes e, quando o atualizador está presente, simulam o empacotamento e a assinatura com chave descartável. Não recebem a chave de produção neste fluxo.
- Um push na `main` testa cada commit da linha principal que contém o workflow. O lote completo precisa passar antes da assinatura. Um merge normal de um PR equivale a uma publicação. Rebase com vários commits pode gerar várias versões.
- O job de publicação exige o repositório oficial e a `main`. Somente ele recebe permissão de escrita. O fluxo bloqueia a publicação se faltar o atualizador. Pushes em `develop` ou branches de trabalho não acionam a publicação.
- A numeração parte da maior Release estável no formato `vX.Y.Z`. Por padrão sobe o patch. Use `[release:minor]` na mensagem final do commit para subir a versão secundária. Use `[release:major]` ou `BREAKING CHANGE:` para subir a principal e sinalizar incompatibilidade.
- O Actions confere os inventários assinados das cinco versões estáveis anteriores disponíveis e gera um ZIP incremental para cada uma, além do ZIP completo, dos dois JSON e das assinaturas. Preserve os anexos das versões publicadas. Uma origem mais antiga pode exigir uma atualização intermediária.

## Falhas e ensaio local

Em caso de falha transitória, confira as tags, os rascunhos e os anexos antes de repetir a execução original. Commits já cobertos pela versão mais recente são ignorados. Nunca reutilize uma tag distribuída. A execução manual na `main` publica de verdade e considera apenas a ponta atual.

Para ensaiar em um clone limpo com o atualizador, use PHP 8.4, Composer, Python 3, Bash, Git e ZIP. O ensaio gera arquivos locais nas pastas `prepared` e `dist` e dispensa credenciais de produção.

```bash
export GITHUB_EVENT_NAME=pull_request GITHUB_SHA="$(git rev-parse HEAD)"
export BASE_SHA="$(git rev-parse origin/main)"
python3 -B .github/scripts/test_release.py
bash .github/scripts/build.sh && python3 .github/scripts/publish.py --preview
```
