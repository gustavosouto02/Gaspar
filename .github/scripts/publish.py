"""Publicação oficial da main. O modo de ensaio não usa credenciais do GitHub."""
import argparse
import base64
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import zipfile

REPO = 'gustavosouto02/Gaspar'
VERSION = re.compile(r'v(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)', re.ASCII)


def output(*cmd, **options):
    return subprocess.check_output(cmd, text=True, **options).strip()


def stable_releases(pages):
    tags = [item['tag_name'] for page in pages for item in page
            if not item['draft'] and not item['prerelease'] and VERSION.fullmatch(item['tag_name'])]
    return sorted(tags, key=lambda t: tuple(map(int, t[1:].split('.'))), reverse=True)


def next_version(tags, message):
    breaking = '[release:major]' in message or 'BREAKING CHANGE:' in message
    if not tags:
        return 'v1.0.0', breaking
    major, minor, patch = map(int, tags[0][1:].split('.'))
    if breaking:
        return f'v{major + 1}.0.0', True
    if '[release:minor]' in message:
        return f'v{major}.{minor + 1}.0', False
    return f'v{major}.{minor}.{patch + 1}', False


def release_target(tags, sha):
    if not tags:
        return True
    latest = output('git', 'rev-parse', '--verify', f'refs/tags/{tags[0]}^{{commit}}')
    if latest == sha or subprocess.run(['git', 'merge-base', '--is-ancestor', sha, latest]).returncode == 0:
        print(f'{sha} já está coberto pela versão {tags[0]}.')
        return False
    subprocess.run(['git', 'merge-base', '--is-ancestor', latest, sha], check=True)
    return True


def check_packages(folder, sha, tag, sources):
    manifest = json.loads((folder / 'manifest.json').read_bytes())
    if (manifest['tag'], manifest['commit']) != (tag, sha) or set(manifest['sources']) != set(sources):
        raise ValueError('Manifesto não corresponde à versão planejada.')
    assets = [folder / name for name in ['manifest.json', 'manifest.sig', 'release.json', 'release.sig']]
    # O PHP serializa o mapa vazio da primeira versão como [].
    for package in [manifest['full'], *(manifest['sources'][tag]['delta'] for tag in sources)]:
        path = folder / package['name']
        if path.parent != folder or path.stat().st_size != package['size']:
            raise ValueError('Arquivo de publicação inesperado.')
        if hashlib.sha256(path.read_bytes()).hexdigest() != package['sha256']:
            raise ValueError('ZIP com hash divergente.')
        with zipfile.ZipFile(path) as archive:
            if archive.testzip() or archive.read('gaspar/release.json') != (folder / 'release.json').read_bytes():
                raise ValueError('Inventário ou ZIP inválido.')
        assets.append(path)
    return assets


def pack(sha, tag, previous, breaking, key, public, work):
    # O job de assinatura não carrega o autoloader nem executa Composer ou código do ZIP.
    with zipfile.ZipFile(f'prepared/{sha}.zip') as archive:
        archive.extractall(work)
    env = dict(os.environ, GASPAR_SIGNING_KEY=str(key), GASPAR_BREAKING=str(int(breaking)))
    folders = [work / origin for origin in previous]
    subprocess.run(['php', 'bin/release.php', work / 'gaspar', sha, tag, *folders], env=env, check=True)
    folder = Path('dist') / tag
    subprocess.run(['php', '.github/scripts/verify.php', folder, public], check=True)
    return check_packages(folder, sha, tag, previous)


def main(preview):
    secret = os.environ.pop('GASPAR_SIGNING_KEY', '').strip()
    token = os.environ.pop('GH_TOKEN', '')
    if not preview:
        if (os.getenv('GITHUB_REPOSITORY') != REPO or os.getenv('GITHUB_REF') != 'refs/heads/main'
                or os.getenv('GITHUB_EVENT_NAME') not in ('push', 'workflow_dispatch') or not token):
            raise RuntimeError('Publicação restrita à main do Gaspar.')
        if not secret or len(base64.b64decode(secret, validate=True)) != 64:
            raise RuntimeError('Configure GASPAR_SIGNING_KEY no Actions.')

    def gh(*args):
        if preview:
            raise RuntimeError('O ensaio não usa o GitHub.')
        return output('gh', *args, env=dict(os.environ, GH_TOKEN=token, GH_REPO=REPO))

    commits = output('bash', '.github/scripts/commits.sh').splitlines()
    with tempfile.TemporaryDirectory() as tmp:
        key = Path(tmp) / 'release.secret'
        public = Path('.github/release.pub')
        if preview:
            public = Path(tmp) / 'release.pub'
            public.write_text(output('php', 'bin/release.php', 'keygen', key))
            tags = []
        else:
            key.touch(mode=0o600)
            key.write_text(secret)
            pages = json.loads(gh('api', '--paginate', '--slurp', f'repos/{REPO}/releases?per_page=100'))
            tags = stable_releases(pages)
        for sha in commits:
            if not release_target(tags, sha):
                continue
            tag, breaking = next_version(tags, output('git', 'show', '-s', '--format=%B', sha))
            if not preview and output('git', 'tag', '-l', tag):
                raise RuntimeError(f'{tag} já está reservada. Confira a tag e os rascunhos no GitHub.')
            previous = tags[:5]
            work = Path(tmp) / sha
            work.mkdir()
            for origin in previous:
                gh('release', 'download', origin, '--pattern', 'release.json', '--pattern', 'release.sig',
                   '--dir', str(work / origin))
                if json.loads((work / origin / 'release.json').read_bytes())['tag'] != origin:
                    raise ValueError('Origem incorreta no inventário.')
            assets = pack(sha, tag, previous, breaking, key, public, work)
            if preview:
                print('Ensaio concluído sem criar tags ou releases.')
                continue
            # GitHub cria a tag no SHA exato ao publicar o rascunho com seus anexos.
            print(gh('release', 'create', tag, '--target', sha, '--title', f'Gaspar {tag}',
                     '--generate-notes', '--latest', *map(str, assets)))
            tags.insert(0, tag)
            # Atualiza apenas a referência local para processar o próximo commit no mesmo push.
            subprocess.run(['git', 'tag', tag, sha], check=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--preview', action='store_true')
    main(parser.parse_args().preview)
