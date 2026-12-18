<?php
declare(strict_types=1);

namespace JaamStore\Admin\Metabox;

/**
 * Service-pages metabox (JS-P2-T41..T45): FAQ sections, terms,
 * licenses/trust badges, contact. The box follows the selected page
 * template; switching template never wipes the other templates' data
 * (only submitted keys are written, core MetaSaver). Sensitive raw
 * badge code / map iframe fields render only for manage_options;
 * the structured badge fields are the seller's path (03 §4ج).
 */
final class Service
{
    /** Registry caps (MetaRegistry max_items / FAQ item cap). */
    public const MAX_FAQ_SECTIONS = 12;
    public const MAX_FAQ_ITEMS = 30;
    public const MAX_TERMS = 60;
    public const MAX_BADGES = 6;
    public const MAX_CHANNELS = 12;

    public const TEMPLATES = [
        'template-faq.php' => 'faq',
        'template-terms.php' => 'terms',
        'template-licenses.php' => 'licenses',
        'template-contact.php' => 'contact',
    ];

    /**
     * @param array<string,mixed> $values decoded values by meta key
     * @param array<string,string[]> $errors
     * @param string[] $warnings
     */
    public static function render(
        string $template,
        array $values,
        bool $isAdmin,
        array $errors = [],
        array $warnings = [],
        string $pageContent = ''
    ): string {
        // Template files live in page-templates/ (00/02 §3), so
        // get_page_template_slug() returns
        // 'page-templates/template-faq.php'; the basename is the
        // canonical key (legacy root values keep working).
        $kind = self::TEMPLATES[basename($template)] ?? null;
        // Only keys this template/role actually renders may be
        // error-summary links (T47 dead-anchor fix).
        $linkable = match ($kind) {
            'faq' => ['_jaam_faq_sections'],
            'terms' => ['_jaam_terms_notice', '_jaam_terms_items'],
            'licenses' => array_merge(
                ['_jaam_licenses_title', '_jaam_licenses_desc', '_jaam_trust_badges'],
                $isAdmin ? ['_jaam_trust_badge_raw'] : []),
            'contact' => array_merge(
                ['_jaam_contact_store_image', '_jaam_contact_hours', '_jaam_contact_channels'],
                $isAdmin ? ['_jaam_contact_map_iframe'] : []),
            default => [],
        };
        $html = '<div class="jaam-metabox">' . Fields::nonce()
            . Fields::summary($errors, $warnings, $linkable);
        if (null === $kind) {
            return $html . '<p class="description">'
                . esc_html__('برای این برگه قالب خدماتی انتخاب نشده است؛ از کشویی «قالب برگه» یکی از قالب‌های سوالات متداول، قوانین، مجوزها یا ارتباط با ما را انتخاب کنید. داده قالب قبلی پاک نمی‌شود و با برگشت به آن برمی‌گردد.', 'jaamstore')
                . '</p></div>';
        }
        $html .= '<p class="description">'
            . esc_html__('تعویض قالب برگه داده این بخش را پاک نمی‌کند؛ با برگشت به همین قالب، داده برمی‌گردد.', 'jaamstore')
            . '</p>';
        return $html . match ($kind) {
            'faq' => self::faq($values, $errors),
            'terms' => self::terms($values, $errors, $pageContent),
            'licenses' => self::licenses($values, $isAdmin, $errors),
            'contact' => self::contact($values, $isAdmin, $errors),
        } . '</div>';
    }

    /**
     * JS-P2-T43 fallback: split TinyMCE page content into accordion
     * items by H2/H3 headings. Used when the terms repeater is empty
     * (previewed in the metabox; the front template consumes the
     * same items in phase 7). Content before the first heading and
     * heading-less content yield no items.
     *
     * @return list<array{title:string,body:string}>
     */
    public static function termsAccordion(string $content): array
    {
        if (!preg_match_all('/<h[23]\b[^>]*>(.*?)<\/h[23]>/is', $content, $m, PREG_OFFSET_CAPTURE)) {
            return [];
        }
        $items = [];
        foreach ($m[0] as $i => [$tag, $offset]) {
            $start = $offset + strlen($tag);
            $end = isset($m[0][$i + 1]) ? $m[0][$i + 1][1] : strlen($content);
            $title = trim(html_entity_decode(strip_tags($m[1][$i][0]), ENT_QUOTES, 'UTF-8'));
            $body = trim(strip_tags(substr($content, $start, $end - $start)));
            if ('' !== $title) {
                $items[] = ['title' => $title, 'body' => $body];
            }
        }
        return $items;
    }

    private static function faq(array $values, array $errors): string
    {
        $sections = is_array($values['_jaam_faq_sections'] ?? null)
            ? $values['_jaam_faq_sections'] : [];
        $storedSections = count($sections);
        if ([] === $sections) {
            $sections = [['title' => '', 'items' => [['question' => '', 'answer' => '']]]];
        }
        $html = Fields::repeaterOpen('faq', 'jaam-field-_jaam_faq_sections',
            self::MAX_FAQ_SECTIONS, $storedSections,
            'هنوز بخش سوالی ثبت نشده است؛ بخش خالی زیر را پر کنید یا «افزودن بخش» را بزنید.');
        foreach ($sections as $si => $section) {
            $section = (array) $section;
            $titleId = 'jaam-faq-section-' . $si;
            $html .= '<fieldset class="jaam-metabox-section" data-jaam-row><legend>'
                . esc_html(sprintf(__('بخش %s', 'jaamstore'), Fields::faDigits((string) ($si + 1)))) . '</legend>'
                . '<p><label for="' . esc_attr($titleId) . '">'
                . esc_html__('عنوان بخش', 'jaamstore') . '</label>'
                . '<input id="' . esc_attr($titleId)
                . '" name="jaam_meta[_jaam_faq_sections][' . $si . '][title]" type="text" value="'
                . esc_attr((string) ($section['title'] ?? '')) . '" class="widefat"></p>'
                . Fields::rowControls('بخش ' . ($si + 1));
            $items = is_array($section['items'] ?? null) ? $section['items'] : [];
            $storedItems = count($items);
            $html .= Fields::repeaterOpen('faq-items', null,
                self::MAX_FAQ_ITEMS, $storedItems,
                'هنوز پرسشی در این بخش نیست؛ ردیف خالی زیر را پر کنید یا «افزودن پرسش» را بزنید.');
            if ($storedItems < self::MAX_FAQ_ITEMS) {
                $items[] = ['question' => '', 'answer' => ''];
            }
            foreach ($items as $qi => $item) {
                $item = (array) $item;
                $qId = 'jaam-faq-q-' . $si . '-' . $qi;
                $aId = 'jaam-faq-a-' . $si . '-' . $qi;
                $html .= '<div class="jaam-repeater-row" data-jaam-row>'
                    . '<p><label for="' . esc_attr($qId) . '">' . esc_html__('پرسش', 'jaamstore') . '</label>'
                    . '<input id="' . esc_attr($qId) . '" name="jaam_meta[_jaam_faq_sections]['
                    . $si . '][items][' . $qi . '][question]" type="text" value="'
                    . esc_attr((string) ($item['question'] ?? '')) . '" class="widefat"></p>'
                    . '<p><label for="' . esc_attr($aId) . '">' . esc_html__('پاسخ', 'jaamstore') . '</label>'
                    . '<textarea id="' . esc_attr($aId) . '" name="jaam_meta[_jaam_faq_sections]['
                    . $si . '][items][' . $qi . '][answer]" rows="3" class="widefat">'
                    . esc_html((string) ($item['answer'] ?? '')) . '</textarea></p>'
                    . Fields::rowControls('پرسش ' . ($qi + 1)) . '</div>';
            }
            $html .= '</div>' . Fields::addButton('افزودن پرسش',
                self::MAX_FAQ_ITEMS, count($items)) . '</fieldset>';
        }
        $html .= '</div>' . Fields::addButton('افزودن بخش',
            self::MAX_FAQ_SECTIONS, count($sections))
            . '<p class="description">' . esc_html__('پرسش بدون پاسخ ذخیره می‌شود ولی در سایت و اسکیما نمایش داده نمی‌شود. در هر بخش حداکثر ۳۰ پرسش.', 'jaamstore') . '</p>';
        return $html . self::fieldError('_jaam_faq_sections', $errors);
    }

    private static function terms(array $values, array $errors, string $pageContent = ''): string
    {
        $err = static fn (string $key): array => $errors[$key] ?? [];
        $items = is_array($values['_jaam_terms_items'] ?? null) ? $values['_jaam_terms_items'] : [];
        $html = Fields::textarea('_jaam_terms_notice', 'متن کادر هشدار بالای صفحه',
            (string) ($values['_jaam_terms_notice'] ?? ''), [
                'rows' => 2, 'errors' => $err('_jaam_terms_notice'),
            ]);
        $html .= '<p class="description">' . esc_html__('اگر بندهای زیر را پر کنید، همان‌ها نمایش داده می‌شوند و بر متن برگه مقدم‌اند؛ اگر خالی باشند، متن برگه بر اساس تیترهای H2 و H3 خودکار آکاردئونی می‌شود. تاریخ آخرین به‌روزرسانی از تاریخ ویرایش برگه خوانده می‌شود.', 'jaamstore') . '</p>'
            . Fields::repeaterOpen('terms', 'jaam-field-_jaam_terms_items',
                self::MAX_TERMS, count($items),
                'هنوز بندی ثبت نشده است؛ ردیف خالی زیر را پر کنید یا «افزودن بند» را بزنید. خالی ماندن یعنی آکاردئون خودکار از متن برگه.');
        $termRows = count($items) < self::MAX_TERMS
            ? array_merge($items, [['title' => '', 'body' => '']]) : $items;
        foreach ($termRows as $i => $row) {
            $row = (array) $row;
            $tId = 'jaam-terms-title-' . $i;
            $bId = 'jaam-terms-body-' . $i;
            $html .= '<div class="jaam-repeater-row" data-jaam-row>'
                . '<p><label for="' . esc_attr($tId) . '">' . esc_html__('سرفصل بند', 'jaamstore') . '</label>'
                . '<input id="' . esc_attr($tId) . '" name="jaam_meta[_jaam_terms_items][' . $i
                . '][title]" type="text" value="' . esc_attr((string) ($row['title'] ?? ''))
                . '" class="widefat"></p>'
                . '<p><label for="' . esc_attr($bId) . '">' . esc_html__('متن بند', 'jaamstore') . '</label>'
                . '<textarea id="' . esc_attr($bId) . '" name="jaam_meta[_jaam_terms_items][' . $i
                . '][body]" rows="4" class="widefat">'
                . esc_html((string) ($row['body'] ?? '')) . '</textarea></p>'
                . Fields::rowControls('بند ' . ($i + 1)) . '</div>';
        }
        $html .= '</div>' . Fields::addButton('افزودن بند', self::MAX_TERMS, count($termRows))
            . self::fieldError('_jaam_terms_items', $errors);
        $hasItems = [] !== array_filter($items, static fn ($row) => is_array($row)
            && ('' !== trim((string) ($row['title'] ?? ''))
                || '' !== trim((string) ($row['body'] ?? ''))));
        if (!$hasItems) {
            $accordion = self::termsAccordion($pageContent);
            if ([] !== $accordion) {
                $html .= '<div class="jaam-terms-accordion-preview"><p class="description">'
                    . esc_html__('پیش‌نمایش آکاردئون خودکار از تیترهای متن برگه (چون تکرارگر خالی است، همین در سایت نمایش داده می‌شود):', 'jaamstore')
                    . '</p>';
                foreach ($accordion as $item) {
                    $html .= '<details class="jaam-accordion-item"><summary>'
                        . esc_html($item['title']) . '</summary><p>'
                        . esc_html($item['body']) . '</p></details>';
                }
                $html .= '</div>';
            }
        }
        return $html;
    }

    private static function licenses(array $values, bool $isAdmin, array $errors): string
    {
        $err = static fn (string $key): array => $errors[$key] ?? [];
        $badges = is_array($values['_jaam_trust_badges'] ?? null) ? $values['_jaam_trust_badges'] : [];
        $html = Fields::text('_jaam_licenses_title', 'عنوان کارت مجوزها',
            (string) ($values['_jaam_licenses_title'] ?? 'مجوزهای شرکت همراه جم اسپادانا'), [
                'max' => 80, 'errors' => $err('_jaam_licenses_title'),
            ]);
        $html .= Fields::textarea('_jaam_licenses_desc', 'متن توضیحی مجوزها',
            (string) ($values['_jaam_licenses_desc'] ?? ''), [
                'rows' => 3, 'errors' => $err('_jaam_licenses_desc'),
            ]);
        // Structured badges: the seller-safe path.
        $html .= '<fieldset class="jaam-metabox-section"><legend>'
            . esc_html__('نمادهای اعتماد (شناسه، لینک و تصویر)', 'jaamstore') . '</legend>'
            . Fields::repeaterOpen('badges', 'jaam-field-_jaam_trust_badges',
                self::MAX_BADGES, count($badges),
                'هنوز نماد ساختاریافته‌ای ثبت نشده است؛ ردیف خالی زیر را پر کنید یا «افزودن نماد» را بزنید.');
        $badgeRows = count($badges) < self::MAX_BADGES
            ? array_merge($badges, [['provider' => 'enamad', 'id' => '', 'url' => '', 'image_id' => 0]])
            : $badges;
        foreach ($badgeRows as $i => $row) {
            $row = (array) $row;
            $html .= '<div class="jaam-repeater-row" data-jaam-row>';
            $pId = 'jaam-badge-provider-' . $i;
            $html .= '<label for="' . esc_attr($pId) . '">' . esc_html__('نهاد', 'jaamstore') . '</label>'
                . '<select id="' . esc_attr($pId) . '" name="jaam_meta[_jaam_trust_badges][' . $i . '][provider]">';
            foreach (['enamad' => 'اینماد', 'samandehi' => 'نشان ملی ثبت (ساماندهی)', 'ecunion' => 'اتحادیه کسب‌وکارهای مجازی'] as $v => $l) {
                $html .= '<option value="' . esc_attr($v) . '"'
                    . ($v === ($row['provider'] ?? '') ? ' selected' : '') . '>'
                    . esc_html($l) . '</option>';
            }
            $html .= '</select>';
            foreach (['id' => 'شناسه نماد', 'url' => 'لینک نماد (https دامنه همان نهاد)'] as $sub => $label) {
                $id = 'jaam-badge-' . $sub . '-' . $i;
                $html .= '<label for="' . esc_attr($id) . '">' . esc_html($label) . '</label>'
                    . '<input id="' . esc_attr($id) . '" name="jaam_meta[_jaam_trust_badges]['
                    . $i . '][' . $sub . ']" type="text" value="'
                    . esc_attr((string) ($row[$sub] ?? '')) . '">';
            }
            $badgeImageId = (int) ($row['image_id'] ?? 0);
            $badgeUrl = $badgeImageId > 0 && function_exists('wp_get_attachment_image_url')
                ? (string) (wp_get_attachment_image_url($badgeImageId, 'medium') ?: '') : '';
            $num = Fields::faDigits((string) ($i + 1));
            // Badge preview + remove (fix round 4): the seller
            // sees which image sits in the row and can clear it.
            $html .= '<input type="hidden" name="jaam_meta[_jaam_trust_badges][' . $i
                . '][image_id]" value="' . esc_attr($badgeImageId > 0 ? (string) $badgeImageId : '')
                . '" data-jaam-badge-image-id>'
                . '<img class="jaam-badge-preview" data-jaam-badge-preview alt=""'
                . ('' !== $badgeUrl ? ' src="' . esc_url($badgeUrl) . '"' : ' hidden') . '>'
                . '<span class="description" data-jaam-badge-empty'
                . ($badgeImageId > 0 ? ' hidden' : '') . '>'
                . esc_html(sprintf(__('برای نماد %s تصویری انتخاب نشده است.', 'jaamstore'), $num))
                . '</span>'
                . '<button type="button" class="button" data-jaam-media-pick-row aria-label="'
                . esc_attr(sprintf(__('انتخاب تصویر نماد %s از رسانه', 'jaamstore'), $num)) . '">'
                . esc_html__($badgeImageId > 0 ? 'تغییر تصویر نماد از رسانه' : 'انتخاب تصویر نماد از رسانه', 'jaamstore')
                . '</button>'
                . '<button type="button" class="button" data-jaam-badge-image-clear aria-label="'
                . esc_attr(sprintf(__('حذف تصویر نماد %s', 'jaamstore'), $num)) . '"'
                . ($badgeImageId > 0 ? '' : ' disabled') . '>'
                . esc_html__('حذف تصویر نماد', 'jaamstore') . '</button>'
                . Fields::rowControls('نماد ' . ($i + 1)) . '</div>';
        }
        $html .= '</div>' . Fields::addButton('افزودن نماد', self::MAX_BADGES, count($badgeRows))
            . self::fieldError('_jaam_trust_badges', $errors) . '</fieldset>';
        if ($isAdmin) {
            $raw = $values['_jaam_trust_badge_raw'] ?? null;
            // Stored value is the extracted struct, not raw code, so
            // the box starts empty; empty submit means NO CHANGE
            // server-side (core MetaSaver) — deleting needs the
            // explicit clear tick below.
            $hasRaw = is_array($raw) && !empty($raw['href']);
            $html .= ($hasRaw
                ? '<p class="description">' . esc_html(sprintf(
                    __('نماد فعلی ثبت شده است: %s — برای جایگزینی، کد تازه را بچسبانید؛ خالی‌گذاشتن یعنی نماد فعلی می‌ماند.', 'jaamstore'),
                    (string) $raw['href'])) . '</p>'
                : '');
            $html .= Fields::textarea('_jaam_trust_badge_raw',
                'کد نماد (فقط مدیر کل؛ الگوی شناخته‌شده استخراج می‌شود)',
                '', [
                    'rows' => 3, 'dir' => 'ltr', 'errors' => $err('_jaam_trust_badge_raw'),
                    'hint' => 'کد را بچسبانید؛ فقط لینک و تصویر با دامنه مجاز همان نهاد نگه داشته می‌شود و اگر رد شود نماد قبلی می‌ماند. کد مدیر کل بر فیلد ساختاریافته مقدم است.',
                ]);
            if ($hasRaw) {
                $html .= '<p><label class="jaam-check">'
                    . '<input type="checkbox" name="jaam_meta[_jaam_trust_badge_raw_clear]"'
                    . ' value="1" data-jaam-badge-raw-clear> '
                    . esc_html__('حذف نماد کد خام فعلی (فقط با تیک این گزینه)', 'jaamstore')
                    . '</label></p>';
            }
        }
        return $html;
    }

    private static function contact(array $values, bool $isAdmin, array $errors): string
    {
        $err = static fn (string $key): array => $errors[$key] ?? [];
        $channels = is_array($values['_jaam_contact_channels'] ?? null)
            ? $values['_jaam_contact_channels'] : [];
        $html = '<p class="description">' . esc_html__('اطلاعات تماس اصلی از تب ۲ پنل خوانده می‌شود؛ فیلد خالی اینجا یعنی همان مقدار تب ۲ نمایش داده می‌شود.', 'jaamstore') . '</p>';
        $html .= Fields::image('_jaam_contact_store_image', 'تصویر کارت فروشگاه',
            is_array($values['_jaam_contact_store_image'] ?? null)
                ? $values['_jaam_contact_store_image'] : null,
            ['presets' => ['gear.webp'], 'errors' => $err('_jaam_contact_store_image')]);
        if ($isAdmin) {
            $map = $values['_jaam_contact_map_iframe'] ?? null;
            $html .= Fields::textarea('_jaam_contact_map_iframe',
                'نقشه فروشگاه (iframe فقط مدیر کل)',
                is_array($map) ? (string) ($map['src'] ?? '') : '', [
                    'rows' => 2, 'dir' => 'ltr', 'errors' => $err('_jaam_contact_map_iframe'),
                    'hint' => 'فقط دامنه‌های مجاز نقشه (گوگل مپ، نشان، بلد) با https پذیرفته می‌شود. خالی‌گذاشتن یعنی نقشه فعلی می‌ماند؛ حذف فقط با تیک زیر است.',
                ]);
            if (is_array($map) && !empty($map['src'])) {
                $html .= '<p><label class="jaam-check">'
                    . '<input type="checkbox" name="jaam_meta[_jaam_contact_map_iframe_clear]"'
                    . ' value="1" data-jaam-map-iframe-clear> '
                    . esc_html__('حذف نقشه فعلی (فقط با تیک این گزینه)', 'jaamstore')
                    . '</label></p>';
            }
        }
        $html .= Fields::text('_jaam_contact_hours', 'ساعت کاری',
            (string) ($values['_jaam_contact_hours'] ?? ''), [
                'max' => 120, 'errors' => $err('_jaam_contact_hours'),
                'hint' => 'خالی یعنی ساعت کاری تب ۲ پنل.',
            ]);
        $html .= '<fieldset class="jaam-metabox-section"><legend>'
            . esc_html__('کانال‌ها و شعب بیشتر', 'jaamstore') . '</legend>'
            . Fields::repeaterOpen('channels', 'jaam-field-_jaam_contact_channels',
                self::MAX_CHANNELS, count($channels),
                'هنوز کانال یا شعبه‌ای ثبت نشده است؛ ردیف خالی زیر را پر کنید یا «افزودن کانال» را بزنید.');
        $channelRows = count($channels) < self::MAX_CHANNELS
            ? array_merge($channels, [['label' => '', 'url' => '', 'note' => '']]) : $channels;
        foreach ($channelRows as $i => $row) {
            $row = (array) $row;
            $html .= '<div class="jaam-repeater-row" data-jaam-row>';
            foreach (['label' => 'نام', 'url' => 'نشانی', 'note' => 'توضیح'] as $sub => $label) {
                $id = 'jaam-channel-' . $sub . '-' . $i;
                $html .= '<label for="' . esc_attr($id) . '">' . esc_html($label) . '</label>'
                    . '<input id="' . esc_attr($id) . '" name="jaam_meta[_jaam_contact_channels]['
                    . $i . '][' . $sub . ']" type="text" value="'
                    . esc_attr((string) ($row[$sub] ?? '')) . '">';
            }
            $html .= Fields::rowControls('کانال ' . ($i + 1)) . '</div>';
        }
        return $html . '</div>' . Fields::addButton('افزودن کانال', self::MAX_CHANNELS, count($channelRows))
            . self::fieldError('_jaam_contact_channels', $errors) . '</fieldset>';
    }

    private static function fieldError(string $key, array $errors): string
    {
        if (empty($errors[$key])) {
            return '';
        }
        return '<p class="jaam-field-error" id="jaam-field-' . esc_attr($key)
            . '-error">' . esc_html(implode(' ', $errors[$key])) . '</p>';
    }
}
