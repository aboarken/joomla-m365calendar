<?php

/**
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace M365Integration\Tests\Unit\Display;

use Joomla\Component\M365integration\Site\Display\Design;
use PHPUnit\Framework\TestCase;

/**
 * The design and the colours chosen in the options.
 */
final class DesignTest extends TestCase
{
    public function testTheFirstDesignIsTheDefault(): void
    {
        self::assertSame(Design::CLASSIC, Design::ALL[0]);
        self::assertSame(Design::CLASSIC, Design::name(null));
        self::assertSame(Design::CLASSIC, Design::name(''));
    }

    public function testAKnownDesignIsKept(): void
    {
        foreach (Design::ALL as $design) {
            self::assertSame($design, Design::name($design));
        }

        self::assertSame(Design::BOLD, Design::name(' Bold '));
    }

    public function testAnUnknownDesignFallsBackToTheDefault(): void
    {
        self::assertSame(Design::CLASSIC, Design::name('neon'));
        self::assertSame(Design::CLASSIC, Design::name(['soft']));
        self::assertSame(Design::CLASSIC, Design::name('soft"><script>'));
    }

    public function testAPartWithItsOwnDesignKeepsIt(): void
    {
        self::assertSame(Design::BOLD, Design::part('cards', 'bold', 'soft'));
        self::assertSame(Design::CLASSIC, Design::part('buttons', 'classic', 'soft'));
    }

    public function testAPartSetToAsTheDesignFollowsThePage(): void
    {
        self::assertSame(Design::MINIMAL, Design::part('buttons', 'inherit', 'minimal'));
        self::assertSame(Design::MINIMAL, Design::part('month', 'inherit', 'minimal'));
        self::assertSame(Design::MINIMAL, Design::part('cards', 'neon', 'minimal'));
    }

    public function testButtonsAreRoundUntilALookIsChosenForThem(): void
    {
        self::assertSame(Design::SOFT, Design::part('buttons', null, 'classic'));
        self::assertSame(Design::SOFT, Design::part('buttons', null, 'bold'));
        // Joomla's Registry returns an option that was never saved as an empty string.
        self::assertSame(Design::SOFT, Design::part('buttons', '', 'bold'));
    }

    public function testTheOtherPartsFollowThePageUntilALookIsChosenForThem(): void
    {
        foreach (['cards', 'filters', 'month'] as $part) {
            self::assertSame(Design::BOLD, Design::part($part, null, 'bold'));
            self::assertSame(Design::BOLD, Design::part($part, '', 'bold'));
        }
    }

    public function testAfterAnUpdateThePageIsClassicWithRoundButtons(): void
    {
        self::assertSame(
            'm365integration-design-classic m365integration-d-buttons-soft m365integration-d-cards-classic'
            . ' m365integration-d-filters-classic m365integration-d-month-classic',
            Design::classes(null)
        );
    }

    public function testTheWrapperNamesTheDesignOfEachPart(): void
    {
        self::assertSame(
            'm365integration-design-soft m365integration-d-buttons-bold m365integration-d-cards-soft'
            . ' m365integration-d-filters-minimal m365integration-d-month-soft',
            Design::classes('soft', ['buttons' => 'bold', 'cards' => 'inherit', 'filters' => 'minimal', 'month' => 'x"y'])
        );
    }

    public function testAColourIsWrittenAsSixHexDigits(): void
    {
        self::assertSame('#17426f', Design::colour('#17426F'));
        self::assertSame('#17426f', Design::colour('  #17426f '));
        self::assertSame('#aabbcc', Design::colour('#abc'));
    }

    public function testAnythingElseIsNotAColour(): void
    {
        foreach (['', 'red', '17426f', '#17426', '#17426f;}body{display:none', 'rgb(1,2,3)', null, 12, ['#17426f']] as $value) {
            self::assertSame('', Design::colour($value));
        }
    }

    public function testTextOnADarkColourIsWhite(): void
    {
        self::assertSame('#ffffff', Design::textOn('#17426f'));
        self::assertSame('#ffffff', Design::textOn('#2b6843'));
        self::assertSame('#ffffff', Design::textOn('#000000'));
    }

    public function testTextOnALightColourIsDark(): void
    {
        self::assertSame('#1b1b1b', Design::textOn('#ffc125'));
        self::assertSame('#1b1b1b', Design::textOn('#ffffff'));
    }

    public function testNoColoursGiveNoRules(): void
    {
        self::assertSame('', Design::colourCss('', ''));
        self::assertSame('', Design::colourCss('blue', null));
    }

    public function testTheAccentColourWinsOverTheOneReadFromTheTemplate(): void
    {
        self::assertSame(
            '.m365integration{--m365integration-accent:#17426f !important;--m365integration-on-accent:#ffffff !important;}',
            Design::colourCss('#17426F', '')
        );
    }

    public function testTheSecondColourComesWithItsTextColour(): void
    {
        self::assertSame(
            '.m365integration{--m365integration-highlight:#ffc125;--m365integration-on-highlight:#1b1b1b;}',
            Design::colourCss('', '#ffc125')
        );
    }

    public function testBothColoursShareOneRule(): void
    {
        $css = Design::colourCss('#17426f', '#2b6843');

        self::assertSame(1, substr_count($css, '{'));
        self::assertStringContainsString('--m365integration-accent:#17426f', $css);
        self::assertStringContainsString('--m365integration-highlight:#2b6843', $css);
    }
}
