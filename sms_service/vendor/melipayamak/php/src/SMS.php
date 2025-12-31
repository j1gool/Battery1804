<?php

namespace Melipayamak;

class SMS
{
    private $username;
    private $password;
    private $baseUrl;

    public function __construct($username, $password, $baseUrl)
    {
        $this->username = $username;
        $this->password = $password;
        $this->baseUrl = $baseUrl;
    }

    public function send($to, $text)
    {
        $url = $this->baseUrl . '/SendSMS/SendSMS';
        $data = [
            'username' => $this->username,
            'password' => $this->password,
            'to' => $to,
            'text' => $text,
            'isflash' => false
        ];

        return $this->makeRequest($url, $data);
    }

    public function sendByBaseNumber($params, $to, $bodyId)
    {
        // استفاده از HTTP API (بدون SOAP)
        $url = 'http://api.payamak-panel.com/post/SendByBaseNumber';
        
        // تبدیل پارامترها به متن
        $text = is_array($params) ? implode(' ', $params) : $params;
        
        $data = [
            'username' => $this->username,
            'password' => $this->password,
            'to' => $to,
            'text' => $text,
            'bodyId' => $bodyId
        ];

        return $this->makeRequest($url, $data);
    }

    public function getStatus($recId)
    {
        $url = $this->baseUrl . '/MessageStatus/MessageStatus';
        $data = [
            'username' => $this->username,
            'password' => $this->password,
            'recId' => $recId
        ];

        return $this->makeRequest($url, $data);
    }

    public function getCredit()
    {
        $url = $this->baseUrl . '/GetCredit/GetCredit';
        $data = [
            'username' => $this->username,
            'password' => $this->password
        ];

        return $this->makeRequest($url, $data);
    }

    private function makeRequest($url, $data)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/x-www-form-urlencoded',
            'User-Agent: Melipayamak-PHP/1.0.0'
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \Exception('cURL Error: ' . $error);
        }

        if ($httpCode !== 200) {
            throw new \Exception('HTTP Error: ' . $httpCode);
        }

        return $response;
    }

    private function makeSoapRequest($url, $method, $data)
    {
        try {
            // ایجاد SOAP client
            $soapClient = new \SoapClient($url . '?wsdl', [
                'trace' => true,
                'exceptions' => true,
                'connection_timeout' => 30,
                'cache_wsdl' => WSDL_CACHE_NONE
            ]);

            // فراخوانی متد SOAP
            $result = $soapClient->$method($data);
            
            // تبدیل نتیجه به آرایه
            if (is_object($result)) {
                return json_decode(json_encode($result), true);
            }
            
            return $result;
            
        } catch (\SoapFault $e) {
            throw new \Exception('SOAP Error: ' . $e->getMessage());
        } catch (\Exception $e) {
            throw new \Exception('Request Error: ' . $e->getMessage());
        }
    }
}
