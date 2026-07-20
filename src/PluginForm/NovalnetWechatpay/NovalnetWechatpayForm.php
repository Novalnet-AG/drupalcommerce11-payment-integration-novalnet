<?php
/**
 * Contains the reirect payment form process.
 *
 * @package    commerce_novalnet
 * @author     Novalnet AG
 * @copyright  Copyright by Novalnet
 * @license    https://www.novalnet.de/payment-plugins/kostenlos/lizenz
 * @version    2.0.0
 */
namespace Drupal\commerce_novalnet\PluginForm\NovalnetWechatpay;

use Drupal\commerce_payment\PluginForm\PaymentOffsiteForm as BasePaymentOffsiteForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_novalnet\Novalnet;
use Symfony\Component\HttpFoundation\RedirectResponse;

class NovalnetWechatpayForm extends BasePaymentOffsiteForm {
  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);
    /** @var \Drupal\commerce_payment\Entity\PaymentInterface $payment */
    $payment = $this->entity;
    $order_id = \Drupal::routeMatch()->getParameter('commerce_order')->id();
    $order = Order::load($order_id);
    $request_parameters = [];
    $configuration = $this->entity->getPaymentGateway()->get('configuration');
    $request_parameters['merchant'] = Novalnet::getMerchantData();
    $request_parameters['customer'] = Novalnet::getCustomerData($order,'novalnet_wechatpay');
    $request_parameters['transaction'] = Novalnet::getTransactionData($order,'novalnet_wechatpay', $payment, $configuration);
    $request_parameters['transaction']['payment_type'] = Novalnet::getPaymentType('novalnet_wechatpay');
    $request_parameters['custom'] = ['lang' => strtoupper(\Drupal::languageManager()->getCurrentLanguage()->getId()),"input1" => "order_id",
      "inputval1"=> $order->id(),];
    $json_data = json_encode($request_parameters);
    $result = Novalnet::sendRequest($json_data, Novalnet::getPaygateURL('payment'));
    $response = json_decode($result);

    if($response->result->status == 'FAILURE'){
        global $base_url;
        $status_text =$response->result->status_text;
        \Drupal::messenger()->addMessage($status_text, 'error');
        $response = new RedirectResponse($base_url . '/checkout/' . $order_id . '/order_information');
        $response->send();
    }

    \Drupal::service('session')->set('novalnet_txn_secret', $response->transaction->txn_secret);
    if (!empty($response->result->redirect_url)) {
       return $this->buildRedirectForm($form, $form_state, $response->result->redirect_url, [], 'post');
    }
  }
}
