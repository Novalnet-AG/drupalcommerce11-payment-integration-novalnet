<?php
/**
 * Novalnet payment method module
 *
 * This module is used for real time processing of
 * Novalnet transaction of customers.
 *
 * @package    commerce_novalnet
 * @author     Novalnet AG
 * @copyright  Copyright by Novalnet
 * @license    https://www.novalnet.de/payment-plugins/kostenlos/lizenz
 * @version    2.0.0
 */
namespace Drupal\commerce_novalnet\Plugin\Commerce\PaymentGateway;

use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_payment\Plugin\Commerce\PaymentGateway\OffsitePaymentGatewayBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\HttpFoundation\Request;
use Drupal\Component\Serialization\Json;
use Drupal\commerce_novalnet\Novalnet;
use Drupal\commerce_payment\Entity\PaymentInterface;
use Drupal\commerce_price\Price;
use Drupal\commerce_payment\Entity\Payment;
use Drupal\Core\RequestStack;
use Drupal\commerce_payment\Entity\PaymentGateway;
use Drupal\Core\StringTranslation\StringTranslationTrait;


/**
 * Provides the Novalnet Paypal payment gateway.
 *
 * @CommercePaymentGateway(
 *   id = "novalnet_paypal",
 *   label = @Translation("PayPal"),
 *   display_label = @Translation("PayPal"),
 *   forms = {
 *     "offsite-payment" = "Drupal\commerce_novalnet\PluginForm\NovalnetPaypal\NovalnetPaypalForm",
 *    "receive-payment" = "Drupal\commerce_payment\PluginForm\PaymentReceiveForm",
 *    "refund-payment" = "Drupal\commerce_payment\PluginForm\PaymentRefundForm",
 *    "void-payment" = "Drupal\commerce_payment\PluginForm\PaymentVoidForm",
 *    "capture-payment" = "Drupal\commerce_payment\PluginForm\PaymentCaptureForm",
 *   },
 *   payment_method_types = {"paypal"},
 * )
 */
class NovalnetPaypal extends OffsitePaymentGatewayBase {
  use StringTranslationTrait;
  private $code = 'novalnet_paypal';
  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'mode' => 'live',
      'display_label' => $this->t('PayPal'),
      'transaction_type' => 'capture',
    ] + parent::defaultConfiguration();
  }
  /**
   * Form the payment configuration field.
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return array
   *   The form structure.
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);
    Novalnet::getCommonFields($form, $this->configuration, $this->code);
    Novalnet::getManualChecklimit($form, $this->configuration);
    return $form;
  }

  /**
   * Validates the element form.
   *
   * @param array $form
   *   The form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    $result = Novalnet::validateParams();
    if ($result) {
      $form_state->setErrorByName('', $this->t('Please fill in all the mandatory fields'));
    }
  }
  /**
   * Submits the element form.
   *
   * @param array $form
   *   The form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    parent::submitConfigurationForm($form, $form_state);
    if (!$form_state->getErrors()) {
      $values = $form_state->getValue($form['#parents']);
      $this->configuration['notification'] = $values['notification'];
      $this->configuration['transaction_type'] = $values['transaction_type'];
      $this->configuration['manual_amount_limit'] = $values['manual_amount_limit'];
    }
  }

  /**
   * {@inheritdoc}
   */

   public function onReturn(OrderInterface $order, Request $request) {

    $result = !empty($request->request->all()) ? $request->request->all() : $request->query->all();
    $response = Novalnet::getTransactionDetails($result);
    $response = Json::decode($response);
  
    // Complete the order.
    Novalnet::completeOrder($response, $this->code, $order, $this->configuration);

    $gateway = NULL;
    if ($order->get('payment_gateway')->target_id) {
      $gateway = PaymentGateway::load($order->get('payment_gateway')->target_id);
    }
    if (!$gateway && !empty($response['transaction']['payment_type'])) {
      $plugin_id = $response['transaction']['payment_type'];
      $gateways = \Drupal::entityTypeManager()
        ->getStorage('commerce_payment_gateway')
        ->loadByProperties(['plugin' => $plugin_id]);
      $gateway = reset($gateways);
    }
    
    $order_state = Novalnet::getOrderState($response['transaction']['status']);
    $payment = Payment::create([
      'type' => 'payment_default',  
      'payment_gateway' => $gateway->id(),
      'payment_gateway_mode' =>  $gateway->getPlugin()->getConfiguration()['mode'] ?? 'test',
      'order_id' => $order->id(),
      'amount' => $order->getTotalPrice(), 
      'remote_state' => $order_state,
      'state' => $order_state,
      'remote_id' => (string) $response['transaction']['tid'],
    ]);

    $order->setPlacedTime(\Drupal::time()->getCurrentTime());
    $order->save();
    $payment->save();
  }

  /**
   * {@inheritdoc}
   */
  public function onCancel(OrderInterface $order, Request $request) {
    if (!empty($request->request->all())) {
      $result = $request->request->all();
    }
    else {
      $result = $request->query->all();
    }
    Novalnet::cancellation($result, $order->id(), $this->code);
  }

  /**
   * {@inheritdoc}
   */
  public function buildPaymentOperations(PaymentInterface $payment) {
    $payment_state = $payment->getState()->getId();
    $operations = [];
    $operations['capture'] = [
        'title' => $this->t('Capture'),
        'page_title' => $this->t('Capture payment'),
        'plugin_form' => 'capture-payment',
        'access' => $payment_state == 'authorization',
      ];
    $operations['void'] = [
      'title' => $this->t('Void'),
      'page_title' => $this->t('Void payment'),
      'plugin_form' => 'void-payment',
      'access' => $payment_state == 'authorization',
    ];
    $operations['refund'] = [
      'title' => $this->t('Refund'),
      'page_title' => $this->t('Refund payment'),
      'plugin_form' => 'refund-payment',
      'access' => in_array($payment_state, ['completed', 'partially_refunded']),
    ];
    return $operations;
  }

  /**
   * {@inheritdoc}
   */
  protected function getDefaultForms() {
    $default_forms = parent::getDefaultForms();
    $default_forms['refund-payment'] = 'Drupal\commerce_payment\PluginForm\PaymentRefundForm';

    return $default_forms;
  }

  /**
  * {@inheritdoc}
  */
  public function capturePayment(PaymentInterface $payment) {
    $this->assertPaymentState($payment, ['authorization']);
    $response = Novalnet::updateTransaction($payment->getRemoteId(), 'capture');
    if ($response['transaction']['status_code'] == '100') {
	  $order_id = \Drupal::routeMatch()->getParameter('commerce_order')->id();
	  $order = Order::load($order_id);
	  $message = $this->t('The transaction has been confirmed on @date, @time', ['@date' => date('Y-m-d'), '@time' => date('H:i:s')]);
	  $transaction_details = $order->getData('transaction_details')['message'];
      $order->setData('transaction_details', ['message' => $transaction_details .'<br />'.'<br />'. $message]);
      $order->save();
      $payment->setState('completed');
      $payment->save();
     }
     else {
       $this->messenger()->addError($response['result']['status_text']);
     }
  }

  /**
  * {@inheritdoc}
  */
  public function voidPayment(PaymentInterface $payment) {
    $this->assertPaymentState($payment, ['pending','authorization']);
    $response = Novalnet::updateTransaction($payment->getRemoteId(), 'cancel');
    if ($response['transaction']['status_code'] == '103') {
	  $order_id = \Drupal::routeMatch()->getParameter('commerce_order')->id();
	  $order = Order::load($order_id);
	  $message = '<br/>' . $this->t('The transaction has been canceled on @date @time', ['@date' => date('Y-m-d'), '@time' => date('H:i:s')]);
	  $transaction_details = $order->getData('transaction_details')['message'];
      $order->setData('transaction_details', ['message' => $transaction_details .'<br />'.'<br />'. $message]);
      $order->save();
      $payment->setState('voided');
      $payment->save();
    }
  }
  
  /**
   * {@inheritdoc}
   */
  public function refundPayment(PaymentInterface $payment, ?Price $amount = NULL) {
		$this->assertPaymentState($payment, ['completed', 'partially_refunded']);
		$response = Novalnet::refund($payment->getRemoteId(), $amount->getNumber());
		if ($response['transaction']['status_code'] == '100') { // Success
			$this->assertRefundAmount($payment, $amount);
			$old_refunded_amount = $payment->getRefundedAmount();
			$new_refunded_amount = $old_refunded_amount->add($amount);
			$payment->setState('refunded');
			$order_id = \Drupal::routeMatch()->getParameter('commerce_order')->id();
			$order = Order::load($order_id);
			$transaction_details = $order->getData('transaction_details')['message'];
			$currency_formatter = \Drupal::service('commerce_price.currency_formatter');
			if ($new_refunded_amount->lessThan($payment->getAmount())) { // If partial refund
				$payment->setState('partially_refunded');
			}
			if ($response['transaction']['status'] == 'DEACTIVATED') { // If transaction deactivated
				$payment->setState('voided');
			}
			$message = $this->t('Refund has been initiated for the TID: @otid with the amount @amount', ['@otid' => $response['transaction']['tid'], '@amount' => $currency_formatter->format($response['transaction']['refund']['amount']/100, $response['transaction']['refund']['currency'])]);
			if (!empty($response['transaction']['refund']['tid'])) {
				$message = $this->t('Refund has been initiated for the TID: @otid with the amount @amount. New TID: @tid for the refunded amount', ['@otid' => $response['transaction']['tid'], '@amount' => $currency_formatter->format($response['transaction']['refund']['amount']/100, $response['transaction']['refund']['currency']), '@tid' => $response['transaction']['refund']['tid']]);
			}
			$this->messenger()->addMessage($message, 'status');
			$order->setData('transaction_details', ['message' => $transaction_details .'<br />'.'<br />'. $message]);
			$order->save();
			$payment->setRefundedAmount($new_refunded_amount);
			$payment->save();
		}
		else { // Failure
			$this->messenger()->addError($response['result']['status_text']);
		}
	}
}
