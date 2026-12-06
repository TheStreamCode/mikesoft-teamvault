<?php
/**
 * Shared TeamVault page header.
 *
 * Expected variables (all optional except the title):
 * - $mstv_page_title       string Translated page title.
 * - $mstv_page_description string Translated one-line introduction.
 * - $mstv_page_accent      string Accent key: marigold|peach|sky|coral.
 * - $mstv_page_mark        string Optional word to wrap in the highlight mark.
 *                          Defaults to the longest word that is not the brand.
 * - $mstv_page_class       string Extra classes for the header element.
 * - $mstv_page_title_class string Extra classes for the h1.
 * - $mstv_page_desc_class  string Extra classes for the description.
 * - $mstv_page_actions     array<int,array{id:string,label:string,style?:string,icon?:string,class?:string,attrs?:string}>
 * - $mstv_page_action      array Legacy single-action form, mapped to $mstv_page_actions.
 *
 * The mark word lets each language highlight its own meaningful word instead of
 * always marking the final token, which in Italian would highlight the brand.
 * Only one primary action is rendered per header; extra primary entries are
 * demoted to secondary so a screen never has two competing blue buttons.
 */

defined('ABSPATH') || exit;

$mstv_page_title = isset($mstv_page_title) ? trim((string) $mstv_page_title) : '';
$mstv_page_description = isset($mstv_page_description) ? trim((string) $mstv_page_description) : '';
$mstv_page_accent = isset($mstv_page_accent) ? (string) $mstv_page_accent : 'marigold';
$mstv_page_mark = isset($mstv_page_mark) ? trim((string) $mstv_page_mark) : '';
$mstv_page_class = isset($mstv_page_class) ? trim((string) $mstv_page_class) : '';
$mstv_page_title_class = isset($mstv_page_title_class) ? trim((string) $mstv_page_title_class) : '';
$mstv_page_desc_class = isset($mstv_page_desc_class) ? trim((string) $mstv_page_desc_class) : '';

$mstv_page_accent = in_array($mstv_page_accent, ['marigold', 'peach', 'sky', 'coral'], true)
    ? $mstv_page_accent
    : 'marigold';

$mstv_header_actions = [];

if (isset($mstv_page_actions) && is_array($mstv_page_actions)) {
    foreach ($mstv_page_actions as $mstv_candidate) {
        if (is_array($mstv_candidate)) {
            $mstv_header_actions[] = $mstv_candidate;
        }
    }
} elseif (isset($mstv_page_action) && is_array($mstv_page_action)) {
    $mstv_header_actions[] = $mstv_page_action;
}

$mstv_title_html = esc_html($mstv_page_title);
$mstv_mark = $mstv_page_mark;

if ($mstv_mark !== '' && $mstv_page_title !== '' && mb_strpos($mstv_page_title, $mstv_mark) === false) {
    $mstv_mark = '';
}

/*
 * Without an explicit mark, highlight the longest word that is not the brand.
 * Marking the last token would highlight "TeamVault" in Italian word order
 * ("Impostazioni TeamVault"), while the longest content word lands on the
 * meaningful term in every bundled language.
 */
if ($mstv_mark === '' && $mstv_page_title !== '') {
    $mstv_words = preg_split('/\s+/u', $mstv_page_title);
    $mstv_words = is_array($mstv_words) ? $mstv_words : [];
    $mstv_longest = '';
    $mstv_longest_length = 0;
    $mstv_brand_words = ['teamvault', 'mikesoft'];

    foreach ($mstv_words as $mstv_word) {
        $mstv_clean = trim($mstv_word, ".,:;!?()[]{}\"'");
        $mstv_word_length = mb_strlen($mstv_clean);

        if ($mstv_clean === '' || $mstv_word_length <= $mstv_longest_length) {
            continue;
        }

        if (in_array(mb_strtolower($mstv_clean), $mstv_brand_words, true)) {
            continue;
        }

        $mstv_longest = $mstv_clean;
        $mstv_longest_length = $mstv_word_length;
    }

    $mstv_mark = $mstv_longest;
}

if ($mstv_mark !== '') {
    $mstv_mark_length = mb_strlen($mstv_mark);
    $mstv_mark_offset = mb_strpos($mstv_page_title, $mstv_mark);

    if ($mstv_mark_offset !== false && $mstv_mark_length > 0) {
        $mstv_before = mb_substr($mstv_page_title, 0, $mstv_mark_offset);
        $mstv_after = mb_substr($mstv_page_title, $mstv_mark_offset + $mstv_mark_length);

        $mstv_title_html = esc_html($mstv_before)
            . '<span class="tv-title-mark">' . esc_html($mstv_mark) . '</span>'
            . esc_html($mstv_after);
    }
}

$mstv_header_classes = 'tv-page-header tv-page-header--' . $mstv_page_accent;
if ($mstv_page_class !== '') {
    $mstv_header_classes .= ' ' . $mstv_page_class;
}

$mstv_title_classes = 'tv-page-title';
if ($mstv_page_title_class !== '') {
    $mstv_title_classes .= ' ' . $mstv_page_title_class;
}

$mstv_desc_classes = 'tv-page-lede';
if ($mstv_page_desc_class !== '') {
    $mstv_desc_classes .= ' ' . $mstv_page_desc_class;
}

$mstv_primary_used = false;
$mstv_rendered_actions = [];

foreach ($mstv_header_actions as $mstv_entry) {
    $mstv_action_id = isset($mstv_entry['id']) ? (string) $mstv_entry['id'] : '';
    $mstv_action_label = isset($mstv_entry['label']) ? (string) $mstv_entry['label'] : '';

    if ($mstv_action_id === '' || $mstv_action_label === '') {
        continue;
    }

    $mstv_action_style = isset($mstv_entry['style']) ? (string) $mstv_entry['style'] : 'primary';
    $mstv_action_style = in_array($mstv_action_style, ['primary', 'secondary', 'danger'], true)
        ? $mstv_action_style
        : 'primary';

    if ($mstv_action_style === 'primary') {
        if ($mstv_primary_used) {
            $mstv_action_style = 'secondary';
        } else {
            $mstv_primary_used = true;
        }
    }

    $mstv_rendered_actions[] = [
        'id' => $mstv_action_id,
        'label' => $mstv_action_label,
        'style' => $mstv_action_style,
        'icon' => isset($mstv_entry['icon']) ? (string) $mstv_entry['icon'] : '',
        'class' => isset($mstv_entry['class']) ? trim((string) $mstv_entry['class']) : '',
        'attrs' => isset($mstv_entry['attrs']) ? (string) $mstv_entry['attrs'] : '',
        'href' => isset($mstv_entry['href']) ? (string) $mstv_entry['href'] : '',
        'type' => (isset($mstv_entry['type']) && $mstv_entry['type'] === 'submit') ? 'submit' : 'button',
    ];
}
?>
<header class="<?php echo esc_attr($mstv_header_classes); ?>">
    <div class="tv-page-header-main">
        <span class="tv-page-mark" aria-hidden="true">
            <span></span><span></span><span></span><span></span>
        </span>
        <h1 class="<?php echo esc_attr($mstv_title_classes); ?>">
            <?php
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from esc_html() parts above.
            echo $mstv_title_html !== '' ? $mstv_title_html : esc_html($mstv_page_title);
            ?>
        </h1>
        <?php if ($mstv_page_description !== '') : ?>
            <p class="<?php echo esc_attr($mstv_desc_classes); ?>"><?php echo esc_html($mstv_page_description); ?></p>
        <?php endif; ?>
    </div>
    <?php if ($mstv_rendered_actions !== []) : ?>
        <div class="tv-page-actions">
            <?php foreach ($mstv_rendered_actions as $mstv_action) : ?>
                <?php
                $mstv_button_classes = 'pdm-btn ';
                $mstv_button_classes .= match ($mstv_action['style']) {
                    'secondary' => 'pdm-btn-secondary',
                    'danger' => 'pdm-btn-danger',
                    default => 'pdm-btn-primary',
                };

                if ($mstv_action['class'] !== '') {
                    $mstv_button_classes .= ' ' . $mstv_action['class'];
                }
                ?>
                <?php if ($mstv_action['href'] !== '') : ?>
                    <a
                        class="<?php echo esc_attr($mstv_button_classes); ?>"
                        id="<?php echo esc_attr($mstv_action['id']); ?>"
                        href="<?php echo esc_url($mstv_action['href']); ?>"
                        <?php
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Callers pass sanitized attributes.
                        echo $mstv_action['attrs'] !== '' ? ' ' . $mstv_action['attrs'] : '';
                        ?>
                    >
                        <?php if ($mstv_action['icon'] !== '') : ?>
                            <?php echo wp_kses(MSTV_Icons::svg($mstv_action['icon'], ['size' => 18]), MSTV_Icons::allowed_html()); ?>
                        <?php endif; ?>
                        <span><?php echo esc_html($mstv_action['label']); ?></span>
                    </a>
                <?php else : ?>
                    <button
                        type="<?php echo esc_attr($mstv_action['type']); ?>"
                        class="<?php echo esc_attr($mstv_button_classes); ?>"
                        id="<?php echo esc_attr($mstv_action['id']); ?>"
                        <?php
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Callers pass sanitized attributes.
                        echo $mstv_action['attrs'] !== '' ? ' ' . $mstv_action['attrs'] : '';
                        ?>
                    >
                        <?php if ($mstv_action['icon'] !== '') : ?>
                            <?php echo wp_kses(MSTV_Icons::svg($mstv_action['icon'], ['size' => 18]), MSTV_Icons::allowed_html()); ?>
                        <?php endif; ?>
                        <span><?php echo esc_html($mstv_action['label']); ?></span>
                    </button>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</header>
