<?php
// سیستم سیگنال‌دهی هوشمند ارزهای دیجیتال

// ==================== تنظیمات پایه ====================
define('API_URL', 'https://api.coingecko.com/api/v3/coins/markets?vs_currency=usd&order=market_cap_desc&per_page=100&page=1&sparkline=true&price_change_percentage=24h');

// ==================== کلاس اصلی سیستم ====================
class CryptoSignalSystem {
    public function fetchCryptoData() {
        try {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => API_URL,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTPHEADER => [
                    'Accept: application/json',
                    'Content-Type: application/json'
                ]
            ]);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($httpCode !== 200 || !$response) {
                throw new Exception("Failed to fetch crypto data. HTTP Code: " . $httpCode);
            }
            
            $data = json_decode($response, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new Exception("Invalid JSON response");
            }
            
            return array_slice($data, 0, 50); // فقط 50 ارز برتر
        } catch (Exception $e) {
            echo "Error fetching crypto data: " . $e->getMessage() . "\n";
            return [];
        }
    }

    public function analyzeData($cryptoData) {
        foreach ($cryptoData as $crypto) {
            $symbol = strtoupper($crypto['symbol']);
            $name = $crypto['name'];
            $currentPrice = $crypto['current_price'];
            $marketCap = $crypto['market_cap'];
            $volume = $crypto['total_volume'];
            $priceChangePercentage = $crypto['price_change_percentage_24h'];

            // تحلیل ساده
            $recommendation = $this->generateRecommendation($priceChangePercentage);
            
            echo sprintf("Symbol: %s | Name: %s | Current Price: $%.2f | Market Cap: $%d | Volume: $%d | 24h Change: %.2f%% | Recommendation: %s\n",
                $symbol, $name, $currentPrice, $marketCap, $volume, $priceChangePercentage, $recommendation);
        }
    }

    private function generateRecommendation($priceChangePercentage) {
        if ($priceChangePercentage > 5) {
            return 'Strong Buy';
        } elseif ($priceChangePercentage > 2) {
            return 'Buy';
        } elseif ($priceChangePercentage < -5) {
            return 'Strong Sell';
        } elseif ($priceChangePercentage < -2) {
            return 'Sell';
        } else {
            return 'Hold';
        }
    }

    public function run() {
        echo "Starting cryptocurrency analysis...\n";
        $cryptoData = $this->fetchCryptoData();
        if (empty($cryptoData)) {
            echo "No crypto data received. Exiting.\n";
            return;
        }
        $this->analyzeData($cryptoData);
        echo "Analysis completed.\n";
    }
}

// ==================== اجرای برنامه ====================
$signalSystem = new CryptoSignalSystem();
$signalSystem->run();
?>
