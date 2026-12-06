<?php
/**
 * Shared TeamVault page header.
 *
 * Expected variables (all optional except the title):
 * - $mstv_page_title       string Translated page title.
 * - $mstv_page_description string Translated one-line introduction.
 * - $mstv_page_accent      string Accent key: marigold|peach|sky|coral.
 * - $mstv_page_class       string Extra classes for the header element.
 * - $mstv_page_title_class string Extra classes for the h1.
 * - $mstv_page_desc_class  string Extra classes for the description.
 * - $mstv_page_action      array{id:string,label:string,icon?:string,class?:string}
 *
 * The last word of the title is wrapped in the TeamVault highlight mark. The
 * title is translated as a whole, so no new translation strings are introduced
 * and every language keeps its own word order.
 */

defined('ABSPATH') || exit;

$mstv_page_title = isset($mstv_page_title) ? trim((string) $mstv_page_title) : '';
$mstv_page_description = isset($mstv_page_description) ? trim((string) $mstv_page_description) : '';
$mstv_page_accent = isset($mstv_page_accent) ? (string) $mstv_page_accent : 'marigold';
$mstv_page_class = isset($mstv_page_class) ? trim((string) $mstv_page_class) : '';
$mstv_page_title_class = isset($mstv_page_title_class) ? trim((string) $mstv_page_title_class) : '';
$mstv_page_desc_class = isset($mstv_page_desc_class) ? trim((string) $mstv_page_desc_class) : '';
$mstv_page_action = isset($mstv_page_action) && is_array($mstv_page_action) ? $mstv_page_action : [];

$mstv_page_accent = in_array($mstv_page_accent, ['marigold', 'peach', 'sky', 'coral'], true)
    ? $mstv_page_accent
    : 'marigold';

$mstv_title_words = $mstv_page_title !== '' ? preg_split('/\s+/u', $mstv_page_title) : [];
$mstv_title_words = is_array($mstv_title_words) ? $mstv_title_words : [];
$mstv_title_last = $mstv_title_words ? (string) array_pop($mstv_title_words) : '';
$mstv_title_lead = implode(' ', $mstv_title_words);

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

$mstv_action_id = isset($mstv_page_action['id']) ? (string) $mstv_page_action['id'] : '';
$mstv_action_label = isset($mstv_page_action['label']) ? (string) $mstv_page_action['label'] : '';
$mstv_action_icon = isset($mstv_page_action['icon']) ? (string) $mstv_page_action['icon'] : '';
$mstv_action_class = isset($mstv_page_action['class']) ? trim((string) $mstv_page_action['class']) : '';
?>
<header class="<?php echo esc_attr($mstv_header_classes); ?>">
    <div class="tv-page-header-main">
        <span class="tv-page-mark" aria-hidden="true">
            <span></span><span></span><span></span><span></span>
        </span>
        <h1 class="<?php echo esc_attr($mstv_title_classes); ?>">
            <?php if ($mstv_title_lead !== '') : ?>
                <?php echo esc_html($mstv_title_lead); ?>
                <span class="tv-title-mark"><?php echo esc_html($mstv_title_last); ?></span>
            <?php else : ?>
                <?php echo esc_html($mstv_title_last); ?>
            <?php endif; ?>
        </h1>
        <?php if ($mstv_page_description !== '') : ?>
            <p class="<?php echo esc_attr($mstv_desc_classes); ?>"><?php echo esc_html($mstv_page_description); ?></p>
        <?php endif; ?>
    </div>
    <?php if ($mstv_action_id !== '' && $mstv_action_label !== '') : ?>
        <div class="tv-page-actions">
            <button
                type="button"
                class="pdm-btn pdm-btn-primary<?php echo $mstv_action_class !== '' ? ' ' . esc_attr($mstv_action_class) : ''; ?>"
                id="<?php echo esc_attr($mstv_action_id); ?>"
            >
                <?php if ($mstv_action_icon === 'plus') : ?>
                    <?php echo wp_kses(MSTV_Icons::svg('plus', ['size' => 18]), MSTV_Icons::allowed_html()); ?>
                <?php endif; ?>
                <span><?php echo esc_html($mstv_action_label); ?></span>
            </button>
        </div>
    <?php endif; ?>
</header>
