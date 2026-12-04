<?php

namespace Webkul\MasterDataManagement\Services;

use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Webkul\MasterDataManagement\Models\CodeList;
use Webkul\MasterDataManagement\Repositories\CodeListRepository;
use Webkul\MasterDataManagement\Repositories\CodeListVersionRepository;
use Webkul\MasterDataManagement\Repositories\CodeRepository;

/**
 * Installs the shared code lists templates draw on, such as countries and currencies, once per install: a list that
 * already exists under the code is reused, so several templates share one list, and only gains the shipped codes a
 * template's sample records need but it lacks.
 */
class CodeListInstaller
{
    public function __construct(
        protected TemplateReader $templateReader,
        protected TemplateValidator $templateValidator,
        protected CodeListRepository $codeListRepository,
        protected CodeRepository $codeRepository,
        protected CodeListVersionRepository $versionRepository,
        protected CodeListPublisher $codeListPublisher,
    ) {}

    /**
     * Get the code list with the code, creating it from the shipped file with a published first version when absent.
     *
     * A list created here reports `wasRecentlyCreated`. An existing list is kept as it is, except that the required
     * codes it lacks are added from the shipped file in a new published version, so earlier versions stay as they were.
     *
     * @param  list<string>  $locales  The locales whose labels are stored.
     * @param  list<string>  $requiredCodes  Codes the list must hold, such as those the sample records use.
     *
     * @throws InvalidArgumentException
     * @throws ValidationException
     */
    public function ensure(string $code, array $locales, array $requiredCodes = []): CodeList
    {
        $existing = $this->codeListRepository->findOneByField('code', $code);

        if ($existing instanceof CodeList) {
            $this->addMissingCodes($existing, $locales, $requiredCodes);

            return $existing;
        }

        $definition = $this->templateReader->readCodeList($code);

        $this->templateValidator->validateCodeList($definition);

        $list = $this->codeListRepository->create(['code' => $code] + $this->templateReader->localized('name', $definition['names'], $locales));

        $draft = $this->codeListRepository->createDraftFrom($list);

        $this->codeRepository->insertLabelled((int) $draft->id, $this->labelled($definition['codes'], $locales));

        $this->codeListPublisher->publish($draft);

        return $list;
    }

    /**
     * Publish a new version of the list that adds the required codes it lacks, taking their labels from the shipped file.
     *
     * Required codes the shipped file does not hold are left out: they are not this installer's to invent.
     *
     * @param  list<string>  $locales
     * @param  list<string>  $requiredCodes
     */
    protected function addMissingCodes(CodeList $list, array $locales, array $requiredCodes): void
    {
        if ($requiredCodes === []) {
            return;
        }

        $current = $this->versionRepository->effectiveOn((int) $list->id, now());

        $held = $current === null ? [] : $this->codeRepository->findManyForVersion((int) $current->id, $requiredCodes)->keys()->all();

        $missing = array_diff($requiredCodes, $held);

        if ($missing === []) {
            return;
        }

        $entries = array_values(array_filter(
            $this->templateReader->readCodeList((string) $list->code)['codes'],
            fn (array $entry): bool => in_array($entry['code'], $missing, true),
        ));

        if ($entries === []) {
            return;
        }

        $draft = $this->codeListRepository->createDraftFrom($list, $current);

        $this->codeRepository->insertLabelled((int) $draft->id, $this->labelled($entries, $locales), $this->codeRepository->nextSort((int) $draft->id));

        $this->codeListPublisher->publish($draft);
    }

    /**
     * The shipped entries as codes with their labels in the locales.
     *
     * @param  list<array<string, mixed>>  $entries
     * @param  list<string>  $locales
     * @return list<array{code: string, labels: array<string, string>}>
     */
    protected function labelled(array $entries, array $locales): array
    {
        return array_map(fn (array $entry): array => [
            'code'   => (string) $entry['code'],
            'labels' => array_map(fn (array $label): string => $label['label'], $this->templateReader->localized('label', $entry['labels'], $locales)),
        ], $entries);
    }
}
