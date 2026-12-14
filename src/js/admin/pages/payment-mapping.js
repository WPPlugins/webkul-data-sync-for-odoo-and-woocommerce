/** Payment mapping admin behavior. */
export default function initPaymentMapping(config) {
  (function () {
    var button = document.getElementById('wkodooconn-refresh-payments');
    var message = document.getElementById('wkodooconn-payment-provider-message');
    button.addEventListener('click', function () {
      button.disabled = true;
      var form = button.closest('form');
      var save = form ? form.querySelector('[type="submit"]') : document.querySelector('#wkodooconn-payments-form [type="submit"]');
      if (save) {
        save.disabled = true;
      }
      var params = new URLSearchParams({
        action: 'wkodooconn_get_payments',
        refresh: '1',
        security: config.nonce
      });
      fetch(config.ajaxUrl, {
        method: 'POST',
        body: params
      }).then(function (response) {
        return response.json();
      }).then(function (response) {
        if (!response.success || response.data.provider_error) {
          throw new Error(response.data && (response.data.provider_error || response.data.message) || config.unableToLoadOdooPayments);
        }
        // Update choices in place so unsaved mappings are not lost.
        document.querySelectorAll('select[name^="payment_mapping["]').forEach(function (select) {
          var saved = select.value;
          select.length = 1;
          var choices = response.data.payment_providers || {};
          Object.keys(choices).forEach(function (id) {
            select.add(new Option(choices[id], id));
          });
          if (saved && !choices[saved]) {
            select.add(new Option(config.unavailableProviderMessage + ' (#' + saved + ')', saved));
          }
          select.value = saved;
          select.disabled = false;
        });
        if (save) {
          save.disabled = false;
        }
        message.textContent = Object.keys(response.data.payment_providers || {}).length ? config.odooPaymentsRefreshed : config.noProvidersMessage;
      }).catch(function (error) {
        message.textContent = error.message;
      }).then(function () {
        button.disabled = false;
      });
    });
  })();
}
