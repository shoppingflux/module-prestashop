<?php
/**
 *  Copyright since 2019 Shopping Feed
 *
 *  NOTICE OF LICENSE
 *
 *  This source file is subject to the Academic Free License (AFL 3.0)
 *  that is bundled with this package in the file LICENSE.md.
 *  It is also available through the world-wide-web at this URL:
 *  https://opensource.org/licenses/AFL-3.0
 *  If you did not receive a copy of the license and are unable to
 *  obtain it through the world-wide-web, please send an email
 *  to tech@202-ecommerce.com so we can send you a copy immediately.
 *
 *  @author    202 ecommerce <tech@202-ecommerce.com>
 *  @copyright Since 2019 Shopping Feed
 *  @license   https://opensource.org/licenses/AFL-3.0  Academic Free License (AFL 3.0)
 */

namespace Tests\OrderImport;

use Order;
use ShoppingfeedAddon\Actions\ActionsHandler;
use ShoppingfeedAddon\OrderImport\Rules\TaxForBusiness;
use ShoppingfeedClasslib\Registry;

/**
 * Order Rules AmazonEbay Test
 */
class OrderRuleTaxForBusinessTest extends AbstractOrdeTestCase
{
    public function testApplicability()
    {
        $apiOrder = $this->getOrderRessourceFromDataset('order-amazon.json');
        $apiOrderBusiness = $this->getOrderRessourceFromDataset('order-amazon-business.json');
        $manmanoOrderBusiness = $this->getOrderRessourceFromDataset('order-manomano-tax-business.json');
        $rule = new TaxForBusiness(['enabled' => true]);
        $ruleDisabled = new TaxForBusiness(['enabled' => false]);

        $this->assertFalse($rule->isApplicable($apiOrder));
        $this->assertFalse($ruleDisabled->isApplicable($apiOrderBusiness));
        $this->assertTrue($rule->isApplicable($apiOrderBusiness));
        $this->assertTrue($rule->isApplicable($manmanoOrderBusiness));
    }

    public function testImportAmazonBusiness()
    {
        $apiOrder = $this->getOrderRessourceFromDataset('order-amazon-business.json');

        $handler = new ActionsHandler();
        $handler->addActions(
            'registerSpecificRules',
            'verifyOrder',
            'createOrderCart',
            'validateOrder',
            'postProcess'
        );
        $handler->setConveyor(
            [
                'id_shop' => 1,
                'id_token' => 1,
                'id_lang' => 1,
                'apiOrder' => $apiOrder,
            ]
        );
        Registry::set('shoppingfeedOrderImportHandler', $handler);

        $processResult = $handler->process('shoppingfeedOrderImport');
        $order = new \Order($handler->getConveyor()['id_order']);
        $tax = round($order->total_paid_tax_incl - $order->total_paid_tax_excl, 2);

        $this->assertTrue($processResult);
        $this->assertEquals(10.74, $tax);
    }

    /**
     * The shipping tax is rounded by the marketplace: the carrier tax rate must be a real rate,
     * and the amount excluding tax absorbs the rounding
     */
    public function testImportAmazonBusinessShippingTaxRate()
    {
        $apiOrder = $this->getOrderRessourceFromDataset('order-amazon-business-shipping-tax.json');

        $handler = new ActionsHandler();
        $handler->addActions(
            'registerSpecificRules',
            'verifyOrder',
            'createOrderCart',
            'validateOrder',
            'postProcess'
        );
        $handler->setConveyor(
            [
                'id_shop' => 1,
                'id_token' => 1,
                'id_lang' => 1,
                'apiOrder' => $apiOrder,
            ]
        );
        Registry::set('shoppingfeedOrderImportHandler', $handler);

        $processResult = $handler->process('shoppingfeedOrderImport');
        $order = new \Order($handler->getConveyor()['id_order']);

        $this->assertTrue($processResult);
        // 1.16 / 5.74 = 20.209 %: the 20 % rate gives back 1.15, one cent from the marketplace amount
        $this->assertEquals(20, (float) $order->carrier_tax_rate);
        $this->assertEquals(5.74, (float) $order->total_shipping_tax_excl);
        $this->assertEquals(6.90, (float) $order->total_shipping_tax_incl);
    }

    /**
     * @dataProvider shippingTaxRateProvider
     */
    public function testResolveSfShippingTaxRate($shippingTaxExcl, $shippingTax, $candidateRates, $expectedRate)
    {
        $actions = new \ShoppingfeedOrderImportActions();

        $this->assertEquals(
            $expectedRate,
            $actions->resolveSfShippingTaxRate($shippingTaxExcl, $shippingTax, $candidateRates)
        );
    }

    public function shippingTaxRateProvider()
    {
        return [
            // Amazon DE business order: 6.90 incl. tax, 1.11 of tax (19.171 %)
            'rounded up tax amount' => [5.79, 1.11, [20, 19, 7], 19.0],
            // 6.90 incl. tax, 1.10 of tax (18.966 %)
            'exact tax amount' => [5.80, 1.10, [20, 19, 7], 19.0],
            // the carrier rate is preferred when several rates match
            'tie between rates' => [0.50, 0.10, [19, 20], 19.0],
            // the closest rate wins over the order of preference
            'closest rate' => [10.00, 2.00, [19, 20], 20.0],
            'no matching rate' => [5.79, 1.11, [20, 7, 0], 19.17],
            'no tax excl amount' => [0, 1.11, [19], 0.0],
        ];
    }

    public function testImportRetifBusiness()
    {
        $apiOrder = $this->getOrderRessourceFromDataset('order-business.json');

        $handler = new ActionsHandler();
        $handler->addActions(
            'registerSpecificRules',
            'verifyOrder',
            'createOrderCart',
            'validateOrder',
            'postProcess'
        );
        $handler->setConveyor(
            [
                'id_shop' => 1,
                'id_token' => 1,
                'id_lang' => 1,
                'apiOrder' => $apiOrder,
            ]
        );
        Registry::set('shoppingfeedOrderImportHandler', $handler);

        $processResult = $handler->process('shoppingfeedOrderImport');
        $order = new \Order($handler->getConveyor()['id_order']);
        $tax = round($order->total_paid_tax_incl - $order->total_paid_tax_excl, 2);

        $this->assertTrue($processResult);
        $this->assertEquals(0, $tax);
    }
}
