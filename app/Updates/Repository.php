<?php

namespace App\Updates;

use Illuminate\Support\Facades\Http;

final class Repository
{
    public function latest(): ?string
    {
        $repo = config('updates.repository');
        $response = Http::timeout(15)->connectTimeout(5)->acceptJson()
            ->get("https://api.github.com/repos/$repo/releases/latest");
        if ($response->status() === 404) {
            return null;
        }
        $tag = $response->throw()->json('tag_name');
        Release::check((bool) preg_match(Release::TAG, $tag), 'Tag inválida.');

        return $tag;
    }

    private function asset(string $tag, string $name, ?string $local, ?string $destination = null): string
    {
        Release::check((bool) preg_match(Release::TAG, $tag) && preg_match('/^[a-zA-Z0-9_.-]+$/D', $name), 'Arquivo inválido.');
        if ($local !== null) {
            if ($destination) {
                Release::check(copy("$local/$name", $destination), 'Falha ao importar pacote.');

                return '';
            }

            return file_get_contents("$local/$name");
        }
        $url = 'https://github.com/'.config('updates.repository')."/releases/download/$tag/$name";
        $request = Http::connectTimeout(8)->timeout($destination && ! BrowserInstallation::home() ? 600 : 30);
        if ($destination) {
            $request->sink($destination);
        }
        $response = $request->get($url)->throw();

        return $destination ? '' : $response->body();
    }

    // Caminha apenas por referências assinadas. Nunca aceita um inventário local divergente.
    public function nextPlan(string $latest, string $key): array
    {
        $current = Release::read(base_path(), $key)['tag'];
        $tag = $latest;
        for ($step = 0; $step < 20; $step++) {
            $manifest = $this->manifest($tag, $key);
            if (isset($manifest['sources'][$current])) {
                return $this->verifiedPlan($tag, $key, null, false, $manifest) + ['latest' => $latest];
            }
            $options = array_keys($manifest['sources'] ?? []);
            usort($options, fn ($a, $b) => version_compare(substr($a, 1), substr($b, 1)));
            $next = $options[0] ?? '';
            Release::check(preg_match(Release::TAG, $next)
                && version_compare(substr($next, 1), substr($tag, 1), '<')
                && version_compare(substr($next, 1), substr($current, 1), '>'),
                'Não há caminho assinado para a instalação atual. Mantenha esta versão e procure o suporte.');
            $tag = $next;
        }
        throw new \RuntimeException('Histórico muito longo. Peça ao suporte uma versão de transição.');
    }

    public function manifest(string $tag, string $key, ?string $local = null): array
    {
        $manifest = Release::verify($this->asset($tag, 'manifest.json', $local), $this->asset($tag, 'manifest.sig', $local), $key);
        Release::check($manifest['tag'] === $tag, 'Manifesto de outra versão.');

        return $manifest;
    }

    public function plan(string $tag, string $key, ?string $local = null, bool $full = false): array
    {
        return $this->verifiedPlan($tag, $key, $local, $full, $this->manifest($tag, $key, $local));
    }

    private function verifiedPlan(string $tag, string $key, ?string $local, bool $full, array $manifest): array
    {
        $base = base_path();
        $current = Release::read($base, $key);
        Release::check($manifest['tag'] === $tag && version_compare(substr($tag, 1), substr($current['tag'], 1), '>'),
            'A versão precisa ser superior à instalada.');
        $from = $manifest['sources'][$current['tag']] ?? null;
        Release::check($from && $from['inventory'] === hash_file('sha256', "$base/release.json"),
            'Origem não homologada. Confira se há uma versão intermediária.');
        $package = $full ? $manifest['full'] : $from['delta'];

        $needsDatabase = false;
        if (BrowserInstallation::home()) {
            $inventory = Release::verify($this->asset($tag, 'release.json', $local), $this->asset($tag, 'release.sig', $local), $key);
            Release::check($inventory['tag'] === $tag && $inventory['commit'] === $manifest['commit'], 'Inventário de outra versão.');
            foreach ($inventory['files'] as $path => $hash) {
                if (str_starts_with($path, 'database/migrations/') && ! isset($current['files'][$path])) {
                    $needsDatabase = true;
                    break;
                }
            }
        }

        return ['tag' => $tag, 'needs_database' => $needsDatabase, 'breaking' => $manifest['breaking']
            || explode('.', $tag)[0] !== explode('.', $current['tag'])[0], 'package' => $package];
    }

    public function download(array $plan, string $destination, ?string $local = null): void
    {
        $package = $plan['package'];
        Release::check($package['size'] > 0 && disk_free_space(dirname($destination)) > $package['size'] + 150_000_000,
            'Espaço insuficiente para baixar a versão.');
        $this->asset($plan['tag'], $package['name'], $local, $destination);
        Release::check(filesize($destination) === $package['size']
            && hash_file('sha256', $destination) === $package['sha256'], 'O pacote está incompleto ou adulterado.');
    }
}
