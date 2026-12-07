<?php

namespace Drupal\ucb_subtonode;

use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\filter\Render\FilteredMarkup;
use Drupal\node\NodeInterface;
use Drupal\text\Plugin\Field\FieldFormatter\TextTrimmedFormatter;
use Drupal\text\TextSummary;

/**
 * Builds the short bulletin body shown on landing pages.
 *
 * In-body headings are turned into paragraphs so a bulletin title stays the only
 * heading for that item. Those headings otherwise sit at the same level as the
 * title.
 */
final class BulletinExcerptBuilder implements TrustedCallbackInterface {

  /**
   * Character length of generated excerpts.
   *
   * The summary ends at a paragraph or sentence boundary before this limit.
   */
  public const LENGTH = 350;

  /**
   * Builds the excerpt render array for a bulletin listing.
   *
   * Uses an editor-written summary when one exists. Otherwise trims the body.
   *
   * @return array{content: array, trimmed: bool}
   *   The excerpt render array, and whether the full body is longer.
   */
  public static function build(NodeInterface $node): array {
    if (!$node->hasField('body') || $node->get('body')->isEmpty()) {
      return ['content' => [], 'trimmed' => FALSE];
    }

    $item = $node->get('body')->first();
    $value = (string) $item->value;
    $summary = trim((string) ($item->summary ?? ''));
    $use_summary = $summary !== '';

    $element = [
      '#type' => 'processed_text',
      '#text' => $use_summary ? $summary : $value,
      '#format' => $item->format,
      '#langcode' => $item->getLangcode(),
    ];
    $element += \Drupal::service('element_info')->getInfo('processed_text');
    $element['#pre_render'][] = [static::class, 'preRender'];

    if ($use_summary) {
      $element['#ucb_bulletin_summary_only'] = TRUE;
      $trimmed = TRUE;
    }
    else {
      $element['#text_summary_trim_length'] = self::LENGTH;
      $generated = (string) \Drupal::service(TextSummary::class)->generate($value, $item->format, self::LENGTH);
      $trimmed = $generated !== $value;
    }

    return ['content' => $element, 'trimmed' => $trimmed];
  }

  /**
   * Pre-render callback: trims a bulletin body and demotes heading tags.
   */
  public static function preRender(array $element): array {
    if (empty($element['#ucb_bulletin_summary_only'])) {
      $element = TextTrimmedFormatter::preRenderSummary($element);
    }

    $markup = (string) ($element['#markup'] ?? '');
    if ($markup === '') {
      return $element;
    }

    // Demote headings to paragraphs so listing titles stay the only headings.
    $markup = preg_replace('/<h[1-6]\b[^>]*>/i', '<p>', $markup) ?? $markup;
    $markup = preg_replace('/<\/h[1-6]>/i', '</p>', $markup) ?? $markup;
    $element['#markup'] = FilteredMarkup::create($markup);
    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['preRender'];
  }

}
