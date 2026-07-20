<?php
/**
 * Contains the form description.
 *
 * @package    commerce_novalnet
 * @author     Novalnet AG
 * @copyright  Copyright by Novalnet
 * @license    https://www.novalnet.de/payment-plugins/kostenlos/lizenz
 * @version    2.0.0
 */
namespace Drupal\commerce_novalnet\PluginForm\NovalnetAch;

use Drupal\commerce_payment\PluginForm\PaymentMethodAddForm as BasePaymentMethodAddForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_novalnet\Novalnet;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * This is NovalnetAchForm.
 */
class NovalnetAchForm extends BasePaymentMethodAddForm {
  use StringTranslationTrait;
  /**
   * Build the credit card payment configuration field.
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
    $configuration = $this->entity->getPaymentGateway()->get('configuration');
    $form['payment_details']['display_title'] =Novalnet::displayPaymentLogo($configuration['display_label'], 'novalnet_ach');
       if ($configuration['mode'] == 'test') {
      $form['payment_details']['test_mode'] = [
        'inside' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#value' => '<br />' . $this->t('Test Mode'),
          '#attributes' => [
            'style' => 'position: relative;
                        background-color: #0080c9;
                        color: #fff;
                        padding: 10px 20px;
                        margin-bottom: 8px;
                        font-size: 10px;
                        text-align: center;
                        text-transform: uppercase;
                        letter-spacing: 1px;
                        line-height: 0.8px;
                        border-radius: 0px 0px 5px 5px;
                        transition: transform 0.5s ease 0.5s;
                        animation: novalnet-test-mode-blinker 2s linear infinite;
                        font-weight: bold;
                        float: right;
                        top: -0px;'
          ],
        ],
      ];
    }
    $form['payment_details']['description'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => '<br />' .Novalnet::getDescription('novalnet_ach'),
      '#attributes' => [
            'style' => 'position: relative;
                         width: 95%;
                        height: auto;
                        background: content-box;
                        font-size: 14px;
                        color: #333;
                        margin: 20px 0px;
                        padding: 1em 1em;
                        border-left: 5px solid #0080c9;
                        box-shadow:0 0 8px 0px rgba(0,0,0,.4);
                        clear: both;
                        word-break:break-word;'
                    ],

    ];
    if (!empty($configuration['notification'])) {
      $form['payment_details']['buyer_notification'] = [
        '#prefix' => '<p>',
        '#markup' => $configuration['notification'],
        '#suffix' => '</p>',
      ];
    }
    $form['payment_details']['key'] = [
      '#type' => 'value',
      '#value' => 'no-value',
    ];
    $form['payment_details'] = $this->buildAchForm($form['payment_details'], $form_state);
    return $form;
  }

  /**
   * Build the ACH payment configuration field.
   *
   * @param array $element
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return array
   *   The form structure.
   */
  public function buildAchForm(array $element, FormStateInterface $form_state) {

    $element['#attributes']['class'] = 'novalnet-ach-form';
    $element['novalnet_ach_account_holder'] = [
      '#type'          => 'textfield',
      '#id'            => 'novalnet_ach_account_holder',
      '#title'         => $this->t('Account holder'),
      '#placeholder'   => $this->t('Account holder'),
      '#attributes'    => [
        'onkeypress'  => 'return /^[\\p{L}\\s]+$/u.test(event.key) || event.key === "Backspace";',
        'pattern'     => '[\\p{L}\\s]+',
        'title'       => 'Only letters (including accented characters) and spaces are allowed',
        'autocomplete' => 'off'
      ],
      '#required'      => true,
    ];
    $element['novalnet_ach_account_number'] = [
      '#type'          => 'textfield',
      '#id'            => 'novalnet_ach_account_number',
      '#title'         => $this->t('Account Number'),
      '#placeholder'   => $this->t('Account Number'),
      '#attributes'    => [
        'onkeypress'   => 'return NovalnetUtility.allowDigits(event)',
        'autocomplete' => 'off'
      ],
      '#required' => true,
    ];
    $element['novalnet_ach_routing_number'] = [
      '#type'          => 'textfield',
      '#id'            => 'novalnet_ach_routing_number',
      '#title'         => $this->t('Routing Number (ABA)'),
      '#placeholder'   => $this->t('Routing Number (ABA)'),
      '#attributes'    => [
        'onkeypress'   => 'return NovalnetUtility.allowDigits(event)',
        'autocomplete' => 'off'
      ],
      '#required' => true,
    ];

    Novalnet::includeFiles($element, 'novalnet_ach', []);
    return $element;
  }
}
