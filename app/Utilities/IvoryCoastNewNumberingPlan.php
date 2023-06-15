<?php


namespace App\Utilities;


/**
 * Class IvoryCoastNewNumberingPlan
 * @author Saliou DIABATE <diabate.ci@gmail.com>
 */
class IvoryCoastNewNumberingPlan
{

    public $telephoneCode = ["225", "00225", "+225"];

    public $orangePrefix = ["07", "08", "09", "47", "48", "49", "57", "58", "59", "67", "68", "69", "77", "78", "79", "87", "88", "89", "97", "98", "99"];
    public $mtnPrefix = ["04", "05", "06", "44", "45", "46", "54", "55", "56", "64", "65", "66", "74", "75", "76", "84", "85", "86", "94", "95", "96"];
    public $moovPrefix = ["01", "02", "03", "41", "42", "43", "51", "52", "53", "61", "62", "63", "71", "72", "73", "81", "82", "83", "91", "92", "93"];

    public $orangeFixePrefix = [];
    public $mtnFixePrefix = [];
    public $moovFixePrefix = [];

    /**
     * @param array $numbers
     * @param bool $addTelephoneCode
     * @param string $telephoneCode
     * @param string $separator
     * @return array|array[]
     */
    public function convertNumbers($numbers = [], $addTelephoneCode = false, $telephoneCode = "+225", $separator = "")
    {
        $convertedPhoneNumbers = [];
        foreach ($numbers as $number) {
            $newNumber = $this->changeNumber($number);
            if (!empty($addTelephoneCode)) {
                $newNumber = $this->addTelephoneCode($newNumber, $telephoneCode);
            }

            if (!empty($separator)) {
                $newNumber = $this->addSeparator($newNumber, $separator);
            }

            array_push($convertedPhoneNumbers, $newNumber);
        }
        return $convertedPhoneNumbers;
    }

    /**
     * @param string $number
     * @param bool $addTelephoneCode
     * @param string $telephoneCode
     * @param string $separator
     * @return string
     */
    public function convertNumber($number, $addTelephoneCode = false, $telephoneCode = "+225", $separator = "")
    {
        $newNumber = $this->changeNumber($number);

        if (!empty($addTelephoneCode)) {
            $newNumber = $this->addTelephoneCode($newNumber, $telephoneCode);
        }

        if (!empty($separator)) {
            $newNumber = $this->addSeparator($newNumber, $separator);
        }

        return $newNumber;
    }

    /**
     * @param $number
     * @return string
     */
    private function changeNumber($number)
    {
        $number = $this->cleanNumber($number);
        $number = $this->removeTelephoneCode($number);
        return $number;
        // return $this->addNewPrefix($number);
    }

    /**
     * @param $number
     * @param string $telephoneCode
     * @return string
     */
    private function addTelephoneCode($number, $telephoneCode = "+225")
    {
        if (strncmp($number, "+", strlen("+")) === 0 || strncmp($number, "00", strlen("00")) === 0) {
            return $number;
        }

        if (empty($telephoneCode)) {
            $telephoneCode = "+225";
        }
        return "$telephoneCode$number";
    }

    /**
     * @param $number
     * @param string $separator
     * @return string
     */
    private function addSeparator($number, $separator = "-")
    {
        if (empty($separator)) {
            $separator = "-";
        }
        return wordwrap($number , 2 , $separator , true);
    }


    /**
     * @param $number
     * @return string|string[]
     */
    private function cleanNumber($number)
    {
        return str_replace([" ", ".", "-", "/"], "", $number);
    }


    /**
     * @param $number
     * @return string|string[]|null
     */
    private function removeTelephoneCode($number)
    {
        foreach ($this->telephoneCode as $code) {
            if (strncmp($number, $code, strlen($code)) === 0) {
                return $this->str_replace_first($code, "", $number);
            }
        }
        return $number;
    }


    /**
     * @param $number
     * @return string
     */
    private function addNewPrefix($number)
    {
        if (strlen($number) < 8) {
            return $number;
        }
        
        if (strlen($number) >= 10 && ($this->isStartWithPrefix($number, ["07", "05", "01"]))) {
            return $number;
        }

        if ($this->isStartWithPrefix($number, $this->orangePrefix)) {
            return "07$number";
        }

        if ($this->isStartWithPrefix($number, $this->mtnPrefix)) {
            return "05$number";
        }

        if ($this->isStartWithPrefix($number, $this->moovPrefix)) {
            return "01$number";
        }

        if ($this->isStartWithPrefix($number, $this->orangeFixePrefix)) {
            return "27$number";
        }

        if ($this->isStartWithPrefix($number, $this->mtnFixePrefix)) {
            return "25$number";
        }

        if ($this->isStartWithPrefix($number, $this->moovFixePrefix)) {
            return "21$number";
        }

        return $number;
    }


    /**
     * @param $number
     * @param array $numbersPrefix
     * @return bool
     */
    private function isStartWithPrefix($number, $numbersPrefix = [])
    {
        foreach ($numbersPrefix as $prefix) {
            if (strncmp($number, $prefix, strlen($prefix)) === 0) {
                return true;
            }
        }
        return false;
    }

    private function str_replace_first($from, $to, $content)
    {
        $from = '/'.preg_quote($from, '/').'/';

        return preg_replace($from, $to, $content, 1);
    }

}