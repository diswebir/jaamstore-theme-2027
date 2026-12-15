/* Keep WooCommerce's native selects as the source of truth for stock, resets and cart submission. */
jQuery($ => {
  $('.variations_form').each(function () {
    const form = $(this);
    const summary = form.closest('.summary');
    const price = summary.children('.price').first();
    const original = price.html();
    const palette = summary.find('.jaam-color-data').first();
    const controls = [];
    form.find('select[name^="attribute_"]').each(function () {
      const select = $(this);
      const label = select.closest('tr').find('label').text();
      const group = $('<div class="color-options" role="group">').attr('aria-label',label).insertAfter(select);
      const colors = this.name === 'attribute_' + palette.attr('data-key') ? palette.data('colors') : [];
      const buttons = [];
      for (const option of this.options) {
        if (!option.value) continue;
        const button = $('<button type="button" aria-pressed="false">').appendTo(group);
        const pill = $('<span>').text(option.text).appendTo(button);
        const color = colors?.find(c => c.title === option.text);
        if (color) $('<i>').css('background-color',color.color).prependTo(pill);
        button.on('click', () => select.val(option.value).trigger('change'));
        buttons.push({button,value:option.value});
      }
      if (!buttons.length) return;
      select.hide();
      controls.push(() => {
        for (const {button,value} of buttons) {
          const option = Array.from(this.options).find(o => o.value === value);
          button.prop('disabled', !option || option.disabled).attr('aria-pressed',String(this.value === value));
        }
      });
    });
    const update = () => controls.forEach(refresh => refresh());
    form.on('change woocommerce_update_variation_values',update);
    form.on('show_variation',(_,variation) => {
      if (variation.price_html && price.length) price.html(variation.price_html);
    });
    form.on('reset_data hide_variation',() => { if (price.length) price.html(original); update(); });
    if (price.length) {
      price.attr('aria-live','polite');
      form.addClass('jaam-live-price');
    }
    update();
  });
});
