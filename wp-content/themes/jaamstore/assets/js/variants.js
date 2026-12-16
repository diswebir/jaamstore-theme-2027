jQuery(($) => {
  $('.variations_form').each(function () {
    const form = $(this);
    const price = form.closest('.summary').find('p.price').first();
    const original = price.html();
    const colors = window.JaamVariants?.[form.data('product_id')] || {};
    form.find('.variations select').each(function () {
      const select = $(this);
      const buttons = new Map();
      const group = $('<div class="color-options" role="group">')
        .attr('aria-label', select.closest('tr').find('label').text().trim() || select.attr('name'))
        .insertAfter(select);
      // WooCommerce still owns validation, matching and the variation ID submitted by the form.
      const originalOptions = select.data('attribute_html');
      const source = originalOptions ? $('<select>').html(originalOptions) : select;
      source.find('option').each(function () {
        if (!this.value) return;
        const value = this.value;
        const button = $('<button type="button">')
          .text(this.text)
          .on('click', () => select.val(select.val() === value ? '' : value).trigger('change'))
          .appendTo(group);
        const color = colors[this.text.trim()];
        if (color) button.prepend($('<i aria-hidden="true">').css('background-color', color));
        buttons.set(value, button);
      });
      if (!buttons.size) return;
      select.addClass('screen-reader-text');
      function sync() {
        const options = new Map(Array.from(select[0].options, (option) => [option.value, option]));
        for (const [value, button] of buttons) {
          const option = options.get(value);
          button
            .prop('disabled', !option || option.disabled || select.prop('disabled'))
            .attr('aria-pressed', String(!!option?.selected));
        }
      }
      sync();
      form.on('woocommerce_update_variation_values reset_data', sync);
      select.on('change', sync);
    });
    if (price.length) {
      price.attr('aria-live', 'polite');
      form
        .on('show_variation', (_, variation) => price.html(variation.price_html || original))
        .on('reset_data', () => price.html(original));
    }
  });
});
