<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Support\Dashboard;

use Capell\Core\Facades\CapellCore;
use Capell\DashboardReports\Contracts\WeeklyDigestSection;
use Capell\DashboardReports\Settings\DashboardReportsDigestSettings;
use Throwable;

/**
 * The sections packages tag for the weekly digest, filtered to installed
 * packages and put in the order chosen in the digest settings.
 */
final class WeeklyDigestSectionRegistry
{
    /**
     * Tagged sections whose package is installed, in the order they were tagged.
     *
     * @return list<WeeklyDigestSection>
     */
    public function available(): array
    {
        $sections = [];

        foreach (app()->tagged(WeeklyDigestSection::TAG) as $section) {
            if ($section instanceof WeeklyDigestSection
                && ! isset($sections[$section->key()])
                && CapellCore::isPackageAvailable($section->package())
                && CapellCore::isPackageInstalled($section->package())) {
                $sections[$section->key()] = $section;
            }
        }

        return array_values($sections);
    }

    /**
     * Available sections in the order chosen in the digest settings. A section
     * the settings do not mention yet goes last.
     *
     * @return list<WeeklyDigestSection>
     */
    public function ordered(): array
    {
        $available = [];

        foreach ($this->available() as $section) {
            $available[$section->key()] = $section;
        }

        $ordered = [];

        foreach ($this->savedOrder() as $key) {
            if (isset($available[$key])) {
                $ordered[] = $available[$key];
                unset($available[$key]);
            }
        }

        return [...$ordered, ...array_values($available)];
    }

    /**
     * @return list<string>
     */
    private function savedOrder(): array
    {
        try {
            $saved = resolve(DashboardReportsDigestSettings::class)->section_order;
        } catch (Throwable) {
            // Before the settings migration has run there is no saved order yet.
            return [];
        }

        return DashboardReportsDigestSettings::keysFrom($saved);
    }
}
