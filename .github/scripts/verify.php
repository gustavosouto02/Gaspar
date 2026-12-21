<?php

use App\Updates\Release;

require __DIR__.'/../../app/Updates/Release.php';

[, $dir, $file] = $argv;
$key = file_get_contents($file);
$inventory = Release::read($dir, $key);
$manifest = Release::verify(file_get_contents("$dir/manifest.json"), file_get_contents("$dir/manifest.sig"), $key);
Release::check($inventory['tag'] === $manifest['tag'] && $inventory['commit'] === $manifest['commit'],
    'O inventário não corresponde ao manifesto.');
