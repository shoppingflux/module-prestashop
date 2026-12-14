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
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The duration column was DECIMAL(10,6): read back as e.g. "1291.291000"
 * (11 chars), it failed the 10 chars size validation for runs of 1000s+.
 * The duration is rounded to 3 decimals anyway, so scale 3 is enough.
 *
 * @param Shoppingfeed $module
 *
 * @return bool
 */
function upgrade_module_2_5_3($module)
{
    return Db::getInstance()->execute(
        'ALTER TABLE `' . _DB_PREFIX_ . 'shoppingfeed_processmonitor` MODIFY `duration` DECIMAL(10,3)'
    );
}
