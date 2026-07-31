<?php

declare(strict_types=1);

namespace Bm1\ProvenExpert\Backend;

/**
 * Renders informational text inside the extension configuration
 * (ext_conf_template.txt, "type=user[...]").
 *
 * Plain text on purpose: whether the return value is treated as HTML differs
 * between TYPO3 versions, and escaped markup would be worse than no markup.
 */
class ConfigurationInfo
{
    /**
     * @param array<string, mixed> $params
     * @param mixed $parentObject
     */
    public function feedback(array &$params, $parentObject = null): string
    {
        return 'Diese Extension ist kostenlos. Wenn sie Ihnen hilft: '
            . 'Bewerten Sie sie auf RatingStar unter https://ratingstar.de/t/bm1 - '
            . 'Mehr Infos: https://ratingstar.de/vs/provenexpert';
    }
}
