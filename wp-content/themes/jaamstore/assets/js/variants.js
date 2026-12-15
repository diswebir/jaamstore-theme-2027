jQuery(($) =>
  $('.variations_form').each(function () {
    const form = $(this),
      price = form.closest('.summary').find('p.price').first(),
      base = price.html();
    form.find('.variations select').each(function () {
      const select = $(this),
        options = $('<div class="color-options">').insertAfter(select);
      select.addClass('screen-reader-text');
      function redraw() {
        options.empty();
        select.find('option').each(function () {
          if (this.value)
            $('<button type="button">')
              .text(this.text)
              .prop('disabled', this.disabled)
              .attr('aria-pressed', this.selected)
              .on('click', () => select.val(this.value).trigger('change'))
              .appendTo(options);
        });
      }
      redraw();
      form.on('woocommerce_update_variation_values', redraw);
      select.on('change', redraw);
    });
    form.on('show_variation', (_, v) => price.html(v.price_html)).on('reset_data', () => price.html(base));
  }),
);
