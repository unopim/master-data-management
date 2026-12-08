<?php

use Illuminate\Support\Facades\Blade;

it('renders a hint as a greyed out info icon followed by the hint text', function () {
    $html = Blade::render('<x-masterdata::hint>Short unique ID.</x-masterdata::hint>');

    expect($html)
        ->toContain('icon-information')
        ->toContain('Short unique ID.')
        ->toContain('text-gray-500')
        ->toContain('aria-hidden="true"')
        ->and(strpos($html, 'icon-information'))->toBeLessThan(strpos($html, 'Short unique ID.'));
});

it('keeps the attributes passed to a hint, such as a Vue condition', function () {
    $html = Blade::render('<x-masterdata::hint v-if="locked" class="mt-3">Locked.</x-masterdata::hint>');

    expect($html)->toContain('v-if="locked"')->toContain('mt-3');
});

it('uses the hint component for every hint in the package views', function () {
    $views = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/src/Resources/views'));

    $offenders = [];

    foreach ($views as $file) {
        if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php') && str_contains(file_get_contents($file->getPathname()), '<x-admin::form.control-group.help')) {
            $offenders[] = $file->getPathname();
        }
    }

    expect($offenders)->toBe([]);
});
