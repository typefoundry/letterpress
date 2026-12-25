<?php

namespace Typefoundry\Letterpress\Css;

use Typefoundry\Letterpress\Inspection\Lint\EmailWarning;

/**
 * A CSS provider that tells what it skipped: the warnings are of its last getCss(), added to the ones of the e-mail.
 */
interface CssWarningsInterface
{
    /**
     * @return list<EmailWarning>
     */
    public function getWarnings(): array;
}
