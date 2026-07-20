/**
 * This file process the novalnet cc related process
 *
 * @category   JS
 * @package    commerce_novalnet
 * @author     Novalnet AG
 * @copyright  Copyright by Novalnet
 * @license    https://www.novalnet.de/payment-plugins/kostenlos/lizenz
 * @version    2.0.0
 */
(function ($, Drupal, drupalSettings, once) {
  'use strict';

  Drupal.behaviors.commerceNovalnetCreditCard = {
    attach: function (context, settings) {

      // Ensure iframe is initialized only once
      once('novalnetCcInit', '#novalnet-cc-iframe', context).forEach(function () {
        Drupal.behaviors.commerceNovalnetCreditCard.loadCcIframe();
      });

      // Ensure form handler is only attached once
      once('novalnetCcFormInit', 'body', context).forEach(function () {
        Drupal.behaviors.commerceNovalnetCreditCard.addSubmitHandler();
        jQuery(document).ajaxComplete(function () {
          Drupal.behaviors.commerceNovalnetCreditCard.addSubmitHandler();
        });
        $(".commerce-payment-form").on('submit', function (e) {
          Drupal.behaviors.commerceNovalnetCreditCard.getNovalnetHash(e);
        });
      });
    },

    loadCcIframe: function () {
      // Load NovalnetUtility script dynamically if not already present
      if (!document.getElementById('novalnet-utility-script')) {
        let linkToAdd = document.createElement('script');
        linkToAdd.id = 'novalnet-utility-script';
        linkToAdd.src = 'https://cdn.novalnet.de/js/v2/NovalnetUtility.js';
        linkToAdd.onload = function () {
          Drupal.behaviors.commerceNovalnetCreditCard.initCreditCardForm();
        };
        document.head.appendChild(linkToAdd);
      } else {
        // Already loaded
        Drupal.behaviors.commerceNovalnetCreditCard.initCreditCardForm();
      }
    },

    initCreditCardForm: function () {

      NovalnetUtility.setClientKey(drupalSettings.commerce_novalnet.novalnet_creditcard.client_key);

      var configurationObject = {
        callback: {
          // Called once the pan_hash created successfully
          on_success: function (data) {
            if (jQuery("input[name='payment_information[add_payment_method][payment_details][pan_hash]']").length) {
              jQuery("input[name='payment_information[add_payment_method][payment_details][pan_hash]']").val(data['hash']);
              jQuery("input[name='payment_information[add_payment_method][payment_details][unique_id]']").val(data['unique_id']);
              jQuery("input[name='payment_information[add_payment_method][payment_details][do_redirect]']").val(data['do_redirect']);
              jQuery("#commerce-checkout-flow-multistep-default").submit();
            } else {
              jQuery("input[name='add_payment_method[payment_details][pan_hash]']").val(data['hash']);
              jQuery("input[name='add_payment_method[payment_details][unique_id]']").val(data['unique_id']);
              jQuery("input[name='add_payment_method[payment_details][do_redirect]']").val(data['do_redirect']);
              jQuery("input[data-drupal-selector='edit-actions-submit']").addClass('submit-add-payment');
              jQuery(".submit-add-payment").click();
            }
            return true;
          },
          // Called in case of an invalid payment data or incomplete input
          on_error: function (data) {
            if (undefined !== data['error_message']) {
              alert(data['error_message']);
              return false;
            }
          },
          // Called in case the Challenge window Overlay (for 3ds2.0) displays
          on_show_overlay: function (data) {
            jQuery('#novalnet-cc-iframe').addClass("overlay");
            jQuery('.overlay').css({
              'position': 'fixed',
              'width': '100%',
              'height': '100%',
              'top': '0',
              'left': '0',
              'right': '0',
              'bottom': '0',
              'background-color': 'rgba(0,0,0,0.5)',
              'z-index': '2',
              'cursor': 'pointer'
            });
          },
          // Called in case the Challenge window Overlay (for 3ds2.0) hided
          on_hide_overlay: function (data) {
            jQuery('#novalnet-cc-iframe').removeClass("overlay");
            jQuery('#novalnet-cc-iframe').removeAttr("style");
          }
        },
        iframe: {
          id: 'novalnet-cc-iframe',
          inline: drupalSettings.commerce_novalnet.novalnet_creditcard.inline_form,
          skip_auth: 1,
          style: {
            container: drupalSettings.commerce_novalnet.novalnet_creditcard.css_text,
            input: drupalSettings.commerce_novalnet.novalnet_creditcard.css_input,
            label: drupalSettings.commerce_novalnet.novalnet_creditcard.css_label,
          },
          text: {
            lang: drupalSettings.commerce_novalnet.novalnet_creditcard.lang,
            error: drupalSettings.commerce_novalnet.novalnet_creditcard.invalid_error,
            card_holder: {
              label: drupalSettings.commerce_novalnet.novalnet_creditcard.card_holder,
              place_holder: drupalSettings.commerce_novalnet.novalnet_creditcard.holder_place_holder,
              error: drupalSettings.commerce_novalnet.novalnet_creditcard.holder_error,
            },
            card_number: {
              label: drupalSettings.commerce_novalnet.novalnet_creditcard.card_number,
              place_holder: drupalSettings.commerce_novalnet.novalnet_creditcard.number_place_holder,
              error: drupalSettings.commerce_novalnet.novalnet_creditcard.number_error,
            },
            expiry_date: {
              label: drupalSettings.commerce_novalnet.novalnet_creditcard.expiry_date,
              place_holder: drupalSettings.commerce_novalnet.novalnet_creditcard.expiry_date_place_holder,
              error: drupalSettings.commerce_novalnet.novalnet_creditcard.expiry_error,
            },
            cvc: {
              label: drupalSettings.commerce_novalnet.novalnet_creditcard.cvc,
              place_holder: drupalSettings.commerce_novalnet.novalnet_creditcard.cvc_place_holder,
              error: drupalSettings.commerce_novalnet.novalnet_creditcard.cvc_error,
            }
          }
        },
        customer: {
          first_name: drupalSettings.commerce_novalnet.novalnet_creditcard.first_name,
          last_name: drupalSettings.commerce_novalnet.novalnet_creditcard.last_name,
          email: drupalSettings.commerce_novalnet.novalnet_creditcard.email,
        },
        transaction: {
          amount: drupalSettings.commerce_novalnet.novalnet_creditcard.amount,
          currency: drupalSettings.commerce_novalnet.novalnet_creditcard.currency,
          test_mode: drupalSettings.commerce_novalnet.novalnet_creditcard.test_mode,
          enforce_3d: drupalSettings.commerce_novalnet.novalnet_creditcard.enforce_3d,
        },
        custom: {
          lang: drupalSettings.commerce_novalnet.novalnet_creditcard.lang,
        }
      };

      NovalnetUtility.createCreditCardForm(configurationObject);
    },

    addSubmitHandler: function () {

      var form = document.getElementById(
        'commerce-checkout-flow-multistep-default'
      );

      if (!form) {
        return;
      }

      if (!form.hasAttribute('data-submit-handler-added')) {

        form.onsubmit = function (e) {
          Drupal.behaviors.commerceNovalnetCreditCard.getNovalnetHash(e);
        };

        form.setAttribute('data-submit-handler-added', 'true');
      }
    },

    getNovalnetHash: function (e) {
      // It will control the getPanHash call, if the pan hash value already assigned to pan_hash
      if ((jQuery("input[name='payment_information[add_payment_method][payment_details][pan_hash]']").val() != undefined && jQuery("input[name='payment_information[add_payment_method][payment_details][pan_hash]']").val() == '') || (jQuery("input[name='add_payment_method[payment_details][pan_hash]']").val() != undefined && jQuery("input[name='add_payment_method[payment_details][pan_hash]']").val() == '')) {

        e.preventDefault();
        e.stopImmediatePropagation();
        NovalnetUtility.getPanHash();
      }
    },
  };
  $(document).ready(function () {

    Drupal.behaviors.commerceNovalnetCreditCard.addSubmitHandler();
    jQuery(document).ajaxComplete(function () {
      Drupal.behaviors.commerceNovalnetCreditCard.addSubmitHandler();
    });

    $(".commerce-payment-form").submit(function (e) {
      Drupal.behaviors.commerceNovalnetCreditCard.getNovalnetHash(e);
    });

  });
})(jQuery, Drupal, drupalSettings, once);