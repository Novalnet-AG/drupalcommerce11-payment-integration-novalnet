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

use Drupal\commerce_payment\Entity\PaymentInterface;
use Drupal\commerce_payment\Entity\PaymentMethodInterface;
use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_payment\Plugin\Commerce\PaymentGateway\OnsitePaymentGatewayBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\commerce_price\Price;
use Drupal\Component\Serialization\Json;
use Drupal\commerce_novalnet\Novalnet;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Provides the Direct Debit Ach payment gateway.
 *
 * @CommercePaymentGateway(
 *   id = "novalnet_ach",
 *   label = @Translation("Direct Debit ACH"),
 *   display_label = @Translation("Direct Debit ACH"),
 *    forms = {
 *    "add-payment-method" ="Drupal\commerce_novalnet\PluginForm\NovalnetAch\NovalnetAchForm",
 *    "receive-payment" = "Drupal\commerce_payment\PluginForm\PaymentReceiveForm",
 *    "refund-payment" = "Drupal\commerce_payment\PluginForm\PaymentRefundForm",
 *   },
 *   payment_method_types = {"novalnet_ach"},
 * )
 */
class NovalnetAch extends OnsitePaymentGatewayBase {
  use StringTranslationTrait;
  private $code = 'novalnet_ach';

  /**
  * {@inheritdoc}
  */
  public function defaultConfiguration() {
    return [
      'mode' => 'live',
      'display_label' => $this->t('Direct Debit ACH'),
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
    $form['display_label']['#access'] = TRUE;
    Novalnet::getCommonFields($form, $this->configuration);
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
    }
  }

  /**
   * {@inheritdoc}
   */
  public function createPayment(PaymentInterface $payment, $capture = true) {
   
    $global_configuration = \Drupal::config('commerce_novalnet.application_settings');
    $this->assertPaymentState($payment, ['new']);
    $payment_details = \Drupal::service('session')->get('payment_details');

    $payment_method = $payment->getPaymentMethod();
    $order_id = \Drupal::routeMatch()->getParameter('commerce_order')->id();
    $order = Order::load($order_id);

    // v2 structure based form parameter
    $request_parameters = [];
    $request_parameters['merchant'] = Novalnet::getMerchantData();
    $request_parameters['customer'] = Novalnet::getCustomerData($order,'novalnet_ach');
    $request_parameters['transaction'] = Novalnet::getTransactionData($order, 'novalnet_ach', $payment, $this->configuration);
    $request_parameters['transaction']['payment_type'] = Novalnet::getPaymentType($this->code);
    $request_parameters['custom'] = ['lang' => strtoupper(\Drupal::languageManager()->getCurrentLanguage()->getId()), "input1" => "order_id",
      "inputval1"=> $order->id(),];
    $request_parameters['transaction']['payment_data']['account_holder'] = $payment_details['novalnet_ach_account_holder'];
    $request_parameters['transaction']['payment_data']['account_number'] = $payment_details['novalnet_ach_account_number'];
    $request_parameters['transaction']['payment_data']['routing_number'] = $payment_details['novalnet_ach_routing_number'];
    $url = 'payment';
    $json_data = json_encode($request_parameters);
    $result = Novalnet::sendRequest($json_data, Novalnet::getPaygateURL($url));
    $response = Json::decode($result);
    \Drupal::service('session')->remove('payment_details');
    if (isset($response['result']['status']) && $response['result']['status_code'] == 100) {
      $payment->setState('completed');
      $payment->setAmount($order->getTotalPrice());
      $payment->setRemoteId($response['transaction']['tid']);
      $payment->setRemoteState($response['transaction']['status']);
      
      Novalnet::completeOrder($response, $this->code, $order, $this->configuration['mode']);
      $order->save();
      $payment->save();
    }
    else {
      Novalnet::cancellation($response, $order->id(), $this->code);
      return false;
    }
  }
   /**
   * {@inheritdoc}
   */
 public function buildPaymentOperations(PaymentInterface $payment) {
    $payment_state = $payment->getState()->getId();
    $operations = [];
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
	public function refundPayment(PaymentInterface $payment, ?Price $amount = NULL) {
		$this->assertPaymentState($payment, ['completed', 'partially_refunded']);
		$response = Novalnet::refund($payment->getRemoteId(), $amount->getNumber());
		if($response['transaction']['status_code'] == '100') { // Success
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
			if(!empty($response['transaction']['refund']['tid'])) {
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
  /**
   * {@inheritdoc}
   */
  public function createPaymentMethod(PaymentMethodInterface $payment_method, array $payment_details) {

    \Drupal::service('session')->set('payment_details', $payment_details);
	$payment_method->setReusable(true);
	$remote_id = $payment_method->getOwnerId();
	$payment_method->setRemoteId($remote_id);
	$payment_method->setExpiresTime(time());
	$payment_method->save();
  }

  /**
   * {@inheritdoc}
   */
  public function deletePaymentMethod(PaymentMethodInterface $payment_method) {
    // Delete the local entity.
    $payment_method->delete();
  }

}
