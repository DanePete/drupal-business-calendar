/**
 * @file
 * Refreshes the holiday rule preview whenever a setting changes.
 */

(($, Drupal, once) => {
  /**
   * Whether a setting changed while a refresh was already running.
   *
   * @type {boolean}
   */
  let pending = false;

  /**
   * Presses the form's "Update preview" button through Drupal's AJAX.
   *
   * Core disables the element that starts an AJAX request until the response
   * arrives, and a disabled input is left out of a submission. The settings
   * therefore carry no #ajax of their own: pressing Save straight after
   * typing fires the field's change event, and only the button is disabled.
   *
   * @param {HTMLFormElement} form
   *   The holiday rule form.
   */
  function refresh(form) {
    const button = form.querySelector('[data-business-calendar-preview]');
    if (!button) {
      return;
    }
    // Core ignores a press while the button's own request runs, so a change
    // made meanwhile is applied when the new preview arrives.
    const busy = Drupal.ajax.instances.some(
      (instance) => instance && instance.element === button && instance.ajaxing,
    );
    if (busy) {
      pending = true;
      return;
    }
    pending = false;
    $(button).trigger('mousedown');
  }

  /**
   * Refreshes the preview after any setting of the holiday rule form changes.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Listens for changes, and applies one made during the last refresh.
   */
  Drupal.behaviors.businessCalendarHolidayRuleForm = {
    attach(context) {
      once(
        'business-calendar-rule-preview',
        '[data-business-calendar-rule-form]',
        context,
      ).forEach((form) => {
        // jQuery's handler also hears changes that scripts trigger with
        // jQuery, which a native listener would miss.
        $(form).on('change', 'input, select, textarea', (event) => {
          if (event.target.type !== 'submit') {
            refresh(form);
          }
        });
      });
      // A replaced preview is attached with itself as the context.
      if (pending && context instanceof Element) {
        const form = context.closest('[data-business-calendar-rule-form]');
        if (form) {
          refresh(form);
        }
      }
    },
  };
})(jQuery, Drupal, once);
