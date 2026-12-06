<?php

declare(strict_types=1);

namespace SimpleSAML\Module\ucoreleasetest\RulesView\Renderer;

use SimpleSAML\Module\ucoreleasetest\RulesView\FilterRenderer;
use SimpleSAML\Module\ucoreleasetest\RulesView\Sentence;
use SimpleSAML\Module\ucoreleasetest\RulesView\Text;

use function array_key_exists;
use function in_array;
use function is_string;

final class AttributeAlterRenderer implements FilterRenderer
{
    #[\Override]
    public function render(array $config): ?array
    {
        [$flags, $options] = Text::split($config);
        foreach ($flags as $flag) {
            if (!in_array($flag, ['%replace', '%remove', '%merge'], true)) {
                return null;
            }
        }
        $replace = in_array('%replace', $flags, true);
        $remove = in_array('%remove', $flags, true);
        $merge = in_array('%merge', $flags, true);

        $subject = $options['subject'] ?? null;
        $pattern = $options['pattern'] ?? null;
        $target = $options['target'] ?? '';
        $replacement = $options['replacement'] ?? null;
        if (
            !is_string($subject) || $subject === '' || !is_string($pattern) || $pattern === ''
            || !is_string($target) || ($replacement !== null && !is_string($replacement))
            || ($replace && $remove)
            || (!$replace && !$remove && !is_string($replacement))
        ) {
            return null;
        }
        $otherTarget = $target !== '' && $target !== $subject;
        if ($remove && $otherTarget) {
            return null;
        }

        $params = ['%subject%' => $subject, '%pattern%' => Text::quoted([$pattern])];
        if (is_string($replacement)) {
            $params['%replacement%'] = Text::quoted([$replacement]);
        }
        if ($remove) {
            $sentences = [new Sentence('Remove the values of %subject% that match %pattern%.', $params)];
        } elseif ($replace) {
            $sentences = [new Sentence(
                is_string($replacement) && array_key_exists('replacement', $options)
                    ? 'Replace each value of %subject% that matches %pattern% with %replacement%.'
                    : 'Replace each value of %subject% that matches %pattern% with the matched text.',
                $params,
            )];
        } else {
            $sentences = [new Sentence(
                'In each value of %subject%, replace the part that matches %pattern% with %replacement%.',
                $params,
            )];
        }
        if ($otherTarget) {
            $sentences[] = new Sentence(
                $merge ? 'The result is merged into %target%.' : 'The result goes to %target%, replacing its values.',
                ['%target%' => $target],
            );
        }

        return $sentences;
    }
}
