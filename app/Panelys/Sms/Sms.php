<?php


namespace Panelys\Sms;


use Panelys\Sms\Utilities\OrangeSmsAPI;

class Sms
{
    public function send($contacts, $content)
    {
        $sms = new OrangeSmsAPI();
        $sms->getTokenFromConsumerKey();
        foreach ($contacts as $contact) {
            $sms->sendSms('tel:+22500000000','tel:+225'.$contact, $content);
        }
    }
}
