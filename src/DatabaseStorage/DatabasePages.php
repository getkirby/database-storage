<?php

namespace Kirby\DatabaseStorage;

use Kirby\Cms\Language;
use Kirby\Cms\Page;
use Kirby\Cms\Pages;
use Kirby\Cms\Site;
use Kirby\Toolkit\Obj;

class DatabasePages extends Pages
{
    public static function fromRows(
        Page|Site $parent,
        string $model,
        bool $draft = false,
    ): static {
        $pages    = new static([], $parent);
        $database = DatabaseConnection::for($model);
        $table    = $model::DATABASE_TABLE;

        $defaultLanguage = Language::ensure('default');
        $currentLanguage = Language::ensure('current');

        $languages = [$defaultLanguage->code()];
        if ($currentLanguage->code() !== $defaultLanguage->code()) {
            $languages[] = $currentLanguage->code();
        }

        $rows = $database->table($table)
            ->where('language', 'in', $languages)
            ->where([
                'parent'   => $parent->uuid()->id(),
                'version'  => 'latest',
                'draft'    => $draft === true ? 1 : 0,
            ])
			->order('num ASC, title ASC')
            ->all();


        $databaseFields = $model::DATABASE_FIELDS;
        $pageRows       = [];
        $rowsBySlug     = [];

        foreach ($rows as $row) {
            $rowsBySlug[$row->slug()][$row->language()] = $row;
        }

        // merge untranslated fields from default language into current language
        foreach ($rowsBySlug as $slug => $languageRows) {
            $currentRow = $languageRows[$currentLanguage->code()] ?? null;
            $defaultRow = $languageRows[$defaultLanguage->code()] ?? null;

            $targetRow = $currentRow ?? $defaultRow;

            if (!$targetRow) {
                continue;
            }

            $rowData = $targetRow->toArray();

            if ($currentRow && $defaultRow && $currentLanguage->code() !== $defaultLanguage->code()) {
                $defaultRowData = $defaultRow->toArray();

                foreach ($databaseFields as $field) {
                    if (empty($rowData[$field]) && !empty($defaultRowData[$field])) {
                        $rowData[$field] = $defaultRowData[$field];
                    }
                }
            }

            $pageRows[] = new Obj($rowData);
        }

        foreach ($pageRows as $row) {
            $pages->add($model::fromRow($parent, $row));
        }

        return $pages;
    }
}
