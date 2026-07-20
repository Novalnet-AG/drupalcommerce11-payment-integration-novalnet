<?php

namespace Drupal\commerce_novalnet\PluginForm\NovalnetPaypal;

use Drupal\commerce_payment\PluginForm\PaymentOffsiteForm as BasePaymentOffsiteForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_novalnet\Novalnet;
use Drupal\commerce_product\Entity\ProductVariation;
use Drupal\commerce_tax\Entity\TaxType;
class NovalnetPaypalForm extends BasePaymentOffsiteForm {

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);
    /** @var \Drupal\commerce_payment\Entity\PaymentInterface $payment */
    $payment = $this->entity;

    $order_id = \Drupal::routeMatch()->getParameter('commerce_order')->id();
    $order = Order::load($order_id);

    $cartInfo = [];
    $totalCentsCalculated = 0;
    $currencyConversionFactor = 1; // Adjust if needed.

    if (!empty($order)) {
      //  Product line items.
      foreach ($order->getItems() as $item) {
        $variation = $item->getPurchasedEntity();
        if ($variation instanceof ProductVariation) {
          $product = $variation->getProduct();
          $productName = html_entity_decode($product->label());
          $productQuantity = $item->getQuantity();
          $unitPrice = (float) $item->getUnitPrice()->getNumber();
          $unitPriceCents = (int) round($unitPrice * 100 * $currencyConversionFactor);

          $lineTotal = $unitPriceCents * $productQuantity;
          $totalCentsCalculated += $lineTotal;

          $cartInfo['line_items'][] = [
            'name' => $productName,
            'price' => $unitPriceCents,
            'quantity' => (int) $productQuantity,
          ];
        }
      }


      // Shipping.
      $shippingAmount = 0;
      foreach ($order->getAdjustments() as $adjustment) {
        if ($adjustment->getType() === 'shipping') {
          $shippingAmount += (float) $adjustment->getAmount()->getNumber();
        }
      }

      $shippingAmountCents = (int) round($shippingAmount * 100 * $currencyConversionFactor);
      $cartInfo['line_items'][] = [
        'name' => 'Shipping',
        'price' => $shippingAmountCents,
        'quantity' => 1,
      ];
      $totalCentsCalculated += $shippingAmountCents;

      //  Tax.
      $taxAmount = 0;
      foreach ($order->getAdjustments() as $adjustment) {
        if ($adjustment->getType() === 'tax') {
          $taxLabel = $adjustment->getLabel();
          $taxValue = (float) $adjustment->getAmount()->getNumber();
          $taxCents = (int) round($taxValue * 100 * $currencyConversionFactor);

          $cartInfo['line_items'][] = [
            'name' => 'Tax1: ' . $taxLabel,
            'price' => $taxCents,
            'quantity' => 1,
          ];
          $taxAmount += $taxCents;
          $totalCentsCalculated += $taxCents;
        }
      }

      //  Promotions (other discounts).
      foreach ($order->getAdjustments() as $adjustment) {
        if ($adjustment->getType() === 'promotion') {
          $adjLabel = $adjustment->getLabel();
          $adjValue = (float) $adjustment->getAmount()->getNumber();
          $adjCents = (int) round($adjValue * 100 * $currencyConversionFactor);

          $cartInfo['line_items'][] = [
            'name' => 'Promotion: ' . $adjLabel,
            'price' => $adjCents,
            'quantity' => 1,
          ];
          $totalCentsCalculated += $adjCents;
        }
      }

      // Add Total Summary.
      $orderTotalCents = (int) round($order->getTotalPrice()->getNumber() * 100 * $currencyConversionFactor);
     
            //  3. Tax - handle both item-level and adjustment-level tax
            $taxAmount = 0;
            // a) From Order-level tax adjustments
            foreach ($order->getAdjustments() as $adjustment) {
              if ($adjustment->getType() === 'tax') {
                $taxLabel = $adjustment->getLabel();
                $taxValue = (float) $adjustment->getAmount()->getNumber();
                $taxCents = (int) round($taxValue * 100 * $currencyConversionFactor);
      
                $cartInfo['line_items'][] = [
                  'name' => 'Tax2: ' . $taxLabel,
                  'price' => $taxCents,
                  'quantity' => 1,
                ];
                $taxAmount += $taxCents;
                $totalCentsCalculated += $taxCents;
              }
            }


          // 3. Determine whether taxes are inclusive or exclusive
          $taxTypes = TaxType::loadMultiple();
          $tax_inclusive = FALSE;
          foreach ($taxTypes as $taxType) {
            $config = $taxType->get('configuration');
            $display_inclusive = !empty($config['display_inclusive']) ? $config['display_inclusive'] : 0;
            if (!empty($display_inclusive) && $display_inclusive == 1) {
              $tax_inclusive = TRUE;
              break;
            }
          }

          //  4. Add tax only if store uses "exclude tax" (display_inclusive = FALSE)
          if ($tax_inclusive === FALSE) {

              foreach ($order->getItems() as $item) {
                foreach ($item->getAdjustments() as $adjustment) {
                  if ($adjustment->getType() === 'tax') {
                    $taxLabel = $adjustment->getLabel();
                    $taxValue = (float) $adjustment->getAmount()->getNumber();
                    $taxCents = (int) round($taxValue * 100 * $currencyConversionFactor);
                    $taxAmount += $taxCents;
                    // $totalCentsCalculated += $taxCents;
                    $cartInfo['line_items'][] = [
                      'name' => 'Tax3: ' . $taxLabel,
                      'price' => $taxCents,
                      'quantity' => 1,
                    ];

                  }
                }
              
            }
          }

      //  Coupons.
      if ($order->hasField('coupons')) {
        $coupons = $order->get('coupons')->referencedEntities();
        if (!empty($coupons)) {
          foreach ($coupons as $coupon) {
            $couponCode = $coupon->getCode();
            // Calculate discount amount from order total difference
            $subtotal = $order->getSubtotalPrice()->getNumber();
            $total = $order->getTotalPrice()->getNumber();
            $discount = $subtotal - $total;
            $shippingAmountValue = $shippingAmountCents ?? '0';
            $taxValue = $taxCents ?? '0';
              $couponAmount = (int) round(($currencyConversionFactor * $discount) * 100) * -1;
              $couponAmountValue = $couponAmount - $shippingAmountValue;
              $couponAmountCents = $couponAmountValue - $taxValue;

              $cartInfo['line_items'][] = [
                'name' => 'Coupon: ' . $couponCode,
                'price' => $couponAmountCents,
                'quantity' => 1,
              ];
              $totalCentsCalculated -= $couponAmountCents;
          }
        }
      }
    }

    // Continue with existing Novalnet build.
    $request_parameters = [];
    $configuration = $this->entity->getPaymentGateway()->get('configuration');
    $request_parameters['merchant'] = Novalnet::getMerchantData();
    $request_parameters['customer'] = Novalnet::getCustomerData($order, 'novalnet_paypal');
    $request_parameters['cart_info'] = $cartInfo;
    $request_parameters['transaction'] = Novalnet::getTransactionData($order, 'novalnet_paypal', $payment, $configuration);
    $request_parameters['transaction']['payment_type'] = Novalnet::getPaymentType('novalnet_paypal');
    $request_parameters['custom'] = ['lang' => strtoupper(\Drupal::languageManager()->getCurrentLanguage()->getId())];

    $url = 'payment';
    if ($configuration['transaction_type'] == 'authorize'
      && (Novalnet::formatAmount($payment->getAmount()->getNumber()) >= $configuration['manual_amount_limit'])) {
      $url = 'authorize';
    }

    $json_data = json_encode($request_parameters);
    $result = Novalnet::sendRequest($json_data, Novalnet::getPaygateURL($url));
    $response = json_decode($result);

    \Drupal::service('session')->set('novalnet_txn_secret', $response->transaction->txn_secret);

    if (!empty($response->result->redirect_url)) {
      return $this->buildRedirectForm($form, $form_state, $response->result->redirect_url, [], 'post');
    }
  }
}
