<?php

declare(strict_types=1);

namespace Hello\Presentation\Front;

use Nette\Application\UI\Template;
use Trilobit\Core\Presentation\Front\FrontPresenter;

/**
 * The hello module's one page. It is drawn inside Core's front layout, which
 * its own layout extends by name, and it loads the module's own script after
 * the shared one.
 */
final class StatusPresenter extends FrontPresenter
{
    public function renderDefault(): void
    {
        $template = $this->getTemplate();
        if (!$template instanceof StatusDefaultTemplate) {
            throw new \LogicException(sprintf(
                'The template of %s has to be a %s.',
                self::class,
                StatusDefaultTemplate::class,
            ));
        }

        $template->pageTitle = 'Hello';
        $template->headline = 'Hello is part of this build';
        $template->facts = [
            'It lives outside src/.',
            'Its namespace is its own.',
        ];
    }

    /**
     * The framework's getTemplate() is final, so the template class is chosen
     * here and checked where it is used.
     */
    protected function createTemplate(?string $class = null): Template
    {
        return parent::createTemplate($class ?? StatusDefaultTemplate::class);
    }
}
