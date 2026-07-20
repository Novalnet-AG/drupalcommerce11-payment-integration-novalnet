/**
 * This file will handle mandate information popup
 *
 * @category   JS
 * @package    commerce_novalnet
 * @author     Novalnet AG
 * @copyright  Copyright by Novalnet
 * @license    https://www.novalnet.de/payment-plugins/kostenlos/lizenz
 * @version    2.0.0
 */

(function ($, Drupal) {
	'use strict';
	Drupal.behaviors.commerceNovalnetDirectDebitSepa = {
		attach: function (context, settings) {
		$(document).ready(function(){
			if($('#nnsepa_ibanconf_bool').val() == 1){
				$('#nnsepa_ibanconf_desc').slideUp();
	  		}
      });
		$("#nnsepa_ibanconf").unbind().click(function() {
		    if ($('#nnsepa_ibanconf_bool').val() == 1) {
              $('#nnsepa_ibanconf_desc').slideDown();
              $('#nnsepa_ibanconf_bool').val(0);

            }
            else {
               $('#nnsepa_ibanconf_desc').slideUp();
               $('#nnsepa_ibanconf_bool').val(1);


            }
        });
        
        // Handle BIC field requirement based on visibility
        function updateBicRequired() {
            var bicDiv = $('#novalnet_sepa_bic_div');
            var bicField = $('#novalnet_sepa_bic');
            if (bicDiv.is(':visible') && bicDiv.css('display') !== 'none') {
                bicField.attr('required', 'required');
            } else {
                bicField.removeAttr('required');
            }
        }
        
        // Monitor IBAN field changes
        $('#novalnet_sepa_iban').on('input keyup change', function() {
            setTimeout(updateBicRequired, 100);
        });
        
        // Initial check
        updateBicRequired();
    },

	};

})(jQuery, Drupal);
