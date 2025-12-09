<?php
// سیستم سیگنال‌دهی هوشمند ارزهای دیجیتال - نسخه دستی
// هر ۳۰ دقیقه به صورت خودکار اجرا می‌شود

// ==================== تنظیمات پایه ====================
define('API_URL', 'https://api.coingecko.com/api/v3/coins/markets?vs_currency=usd&order=market_cap_desc&per_page=100&page=1&sparkline=true&price_change_percentage=24h');
define('TECHNICAL_WEIGHT', 0.6);
define('FUNDAMENTAL_WEIGHT', 0.4);
define('UPDATE_INTERVAL', 1800); // 30 دقیقه به ثانیه

// ==================== کلاس اصلی سیستم ====================
class AdvancedCryptoSignalSystem {
    private $lastUpdateTime;
    private $analysisResults = [];
    
    public function __construct() {
        $this->lastUpdateTime = time();
    }
    
    // ==================== دریافت داده‌های بازار ====================
    public function fetchCryptoData() {
        try {
            $url = "https://api.coingecko.com/api/v3/coins/markets?vs_currency=usd&order=market_cap_desc&per_page=100&page=1&sparkline=true&price_change_percentage=24h";
            
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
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
            error_log("Error fetching crypto data: " . $e->getMessage());
            return [];
        }
    }
    
    // ==================== تحلیل تکنیکال پیشرفته ====================
    private function advancedTechnicalAnalysis($crypto) {
        $sparkline = $crypto['sparkline_in_7d']['price'] ?? array_fill(0, 100, $crypto['current_price']);
        $prices = array_slice($sparkline, -100);
        
        // محاسبه RSI پیشرفته
        $rsi = $this->calculateAdvancedRSI($prices);
        
        // محاسبه MACD
        $macd = $this->calculateMACD($prices);
        
        // تحلیل پرایس اکشن
        $priceAction = $this->analyzePriceAction($prices);
        
        // تشخیص حمایت و مقاومت
        $supportResistance = $this->identifySupportResistance($prices);
        
        // محاسبه نوسان
        $volatility = $this->calculateVolatility($prices);
        
        // تشخیص قدرت روند
        $trendStrength = $this->calculateTrendStrength($prices);
        
        // تحلیل حجم
        $volumeAnalysis = $this->analyzeVolume($crypto);
        
        return [
            'rsi' => $rsi['value'],
            'rsi_trend' => $rsi['trend'],
            'rsi_divergence' => $rsi['divergence'],
            'macd_line' => $macd['macd_line'],
            'signal_line' => $macd['signal_line'],
            'macd_histogram' => $macd['histogram'],
            'macd_trend' => $macd['trend'],
            'price_action' => $priceAction,
            'support_levels' => $supportResistance['support'],
            'resistance_levels' => $supportResistance['resistance'],
            'volatility' => $volatility,
            'trend_strength' => $trendStrength,
            'volume_score' => $volumeAnalysis['score'],
            'volume_trend' => $volumeAnalysis['trend'],
            'technical_score' => $this->calculateTechnicalScore($rsi, $macd, $trendStrength, $volatility)
        ];
    }
    
    private function calculateAdvancedRSI($prices, $period = 14) {
        $changes = [];
        for ($i = 1; $i < count($prices); $i++) {
            $changes[] = $prices[$i] - $prices[$i - 1];
        }
        
        $gains = $losses = 0;
        for ($i = 0; $i < $period; $i++) {
            if ($changes[$i] > 0) $gains += $changes[$i];
            else $losses += abs($changes[$i]);
        }
        
        $avgGain = $gains / $period;
        $avgLoss = $losses / $period;
        
        for ($i = $period; $i < count($changes); $i++) {
            $change = $changes[$i];
            if ($change > 0) {
                $avgGain = (($avgGain * ($period - 1)) + $change) / $period;
                $avgLoss = ($avgLoss * ($period - 1)) / $period;
            } else {
                $avgLoss = (($avgLoss * ($period - 1)) + abs($change)) / $period;
                $avgGain = ($avgGain * ($period - 1)) / $period;
            }
        }
        
        $rs = $avgLoss != 0 ? $avgGain / $avgLoss : 100;
        $rsi = 100 - (100 / (1 + $rs));
        
        // تشخیص واگرایی
        $divergence = $this->checkDivergence($prices, $rsi);
        
        return [
            'value' => round($rsi, 2),
            'trend' => $this->calculateRSITrend($prices, $rsi),
            'divergence' => $divergence,
            'overbought' => $rsi > 70,
            'oversold' => $rsi < 30
        ];
    }
    
    private function calculateMACD($prices, $fastPeriod = 12, $slowPeriod = 26, $signalPeriod = 9) {
        $emaFast = $this->calculateEMA($prices, $fastPeriod);
        $emaSlow = $this->calculateEMA($prices, $slowPeriod);
        
        $macdLine = [];
        for ($i = 0; $i < count($emaSlow); $i++) {
            $macdLine[] = $emaFast[$i + count($emaFast) - count($emaSlow)] - $emaSlow[$i];
        }
        
        $signalLine = $this->calculateEMA($macdLine, $signalPeriod);
        $histogram = end($macdLine) - end($signalLine);
        
        return [
            'macd_line' => round(end($macdLine), 4),
            'signal_line' => round(end($signalLine), 4),
            'histogram' => round($histogram, 4),
            'trend' => $this->determineMACDTrend($macdLine, $signalLine),
            'signal' => $this->getMACDSignal($macdLine, $signalLine)
        ];
    }
    
    private function calculateEMA($prices, $period) {
        $k = 2 / ($period + 1);
        $ema = [];
        $ema[0] = $prices[0];
        
        for ($i = 1; $i < count($prices); $i++) {
            $ema[$i] = $prices[$i] * $k + $ema[$i - 1] * (1 - $k);
        }
        
        return $ema;
    }
    
    private function analyzePriceAction($prices) {
        $analysis = [
            'trend' => 'neutral',
            'momentum' => 'neutral',
            'pattern' => 'none',
            'candles' => $this->analyzeCandlePatterns($prices)
        ];
        
        // تشخیص روند
        $last20 = array_slice($prices, -20);
        $first = reset($last20);
        $last = end($last20);
        
        if ($last > $first * 1.05) {
            $analysis['trend'] = 'bullish';
        } elseif ($last < $first * 0.95) {
            $analysis['trend'] = 'bearish';
        }
        
        // تشخیص مومنتوم
        $recentChanges = [];
        for ($i = 1; $i < count($prices); $i++) {
            $recentChanges[] = ($prices[$i] - $prices[$i - 1]) / $prices[$i - 1] * 100;
        }
        
        $avgChange = array_sum(array_slice($recentChanges, -10)) / 10;
        if ($avgChange > 0.5) $analysis['momentum'] = 'bullish';
        elseif ($avgChange < -0.5) $analysis['momentum'] = 'bearish';
        
        return $analysis;
    }
    
    private function identifySupportResistance($prices) {
        $levels = ['support' => [], 'resistance' => []];
        $window = 5;
        
        for ($i = $window; $i < count($prices) - $window; $i++) {
            $current = $prices[$i];
            $isSupport = true;
            $isResistance = true;
            
            for ($j = 1; $j <= $window; $j++) {
                if ($prices[$i - $j] < $current || $prices[$i + $j] < $current) {
                    $isResistance = false;
                }
                if ($prices[$i - $j] > $current || $prices[$i + $j] > $current) {
                    $isSupport = false;
                }
            }
            
            if ($isSupport) {
                $levels['support'][] = $current;
            } elseif ($isResistance) {
                $levels['resistance'][] = $current;
            }
        }
        
        return $levels;
    }
    
    private function calculateVolatility($prices) {
        $returns = [];
        for ($i = 1; $i < count($prices); $i++) {
            $returns[] = log($prices[$i] / $prices[$i - 1]);
        }
        
        $stdDev = sqrt(array_sum(array_map(function($x) use ($returns) {
            return pow($x - array_sum($returns)/count($returns), 2);
        }, $returns)) / count($returns));
        
        return round($stdDev * sqrt(365) * 100, 2); // نوسان سالانه به درصد
    }
    
    private function calculateTrendStrength($prices) {
        $x = range(1, count($prices));
        $y = $prices;
        
        $n = count($x);
        $sumX = array_sum($x);
        $sumY = array_sum($y);
        $sumXY = 0;
        $sumX2 = 0;
        
        for ($i = 0; $i < $n; $i++) {
            $sumXY += $x[$i] * $y[$i];
            $sumX2 += $x[$i] * $x[$i];
        }
        
        $slope = ($n * $sumXY - $sumX * $sumY) / ($n * $sumX2 - $sumX * $sumX);
        $rSquared = 0;
        
        if ($n > 1) {
            $yMean = $sumY / $n;
            $ssTot = $ssRes = 0;
            for ($i = 0; $i < $n; $i++) {
                $ssTot += pow($y[$i] - $yMean, 2);
                $ssRes += pow($y[$i] - ($slope * $x[$i] + ($sumY - $slope * $sumX) / $n), 2);
            }
            $rSquared = 1 - ($ssRes / $ssTot);
        }
        
        return round($rSquared, 2);
    }
    
    private function analyzeVolume($crypto) {
        $volume = $crypto['total_volume'] ?? 0;
        $marketCap = $crypto['market_cap'] ?? 1;
        $volumeRatio = $volume / $marketCap;
        
        $score = min(100, $volumeRatio * 1000);
        $trend = 'neutral';
        
        if ($volumeRatio > 0.1) $trend = 'very_high';
        elseif ($volumeRatio > 0.05) $trend = 'high';
        elseif ($volumeRatio > 0.02) $trend = 'medium';
        else $trend = 'low';
        
        return ['score' => $score, 'trend' => $trend];
    }
    
    // ==================== تحلیل بنیادی ====================
    private function fundamentalAnalysis($crypto) {
        $marketCap = $crypto['market_cap'] ?? 0;
        $volume = $crypto['total_volume'] ?? 0;
        $ath = $crypto['ath'] ?? $crypto['current_price'];
        $atl = $crypto['atl'] ?? $crypto['current_price'];
        $current = $crypto['current_price'];
        
        // نمره نقدینگی
        $liquidityScore = min(100, ($volume / max(1, $marketCap)) * 1000);
        
        // فاصله از ATH
        $athDistance = $ath > 0 ? (($current - $atl) / ($ath - $atl)) * 100 : 50;
        
        // سلامت بازار
        $marketHealth = $this->calculateMarketHealth($current, $ath, $atl, $volume, $marketCap);
        
        return [
            'market_cap' => $marketCap,
            'volume' => $volume,
            'liquidity_score' => $liquidityScore,
            'ath_distance' => $athDistance,
            'market_health' => $marketHealth,
            'fundamental_score' => $this->calculateFundamentalScore($liquidityScore, $marketHealth, $athDistance)
        ];
    }
    
    private function calculateMarketHealth($current, $ath, $atl, $volume, $marketCap) {
        $priceToATH = $ath > 0 ? ($current / $ath) * 100 : 100;
        $volumeToMarketCap = $marketCap > 0 ? ($volume / $marketCap) * 100 : 0;
        
        return ($priceToATH * 0.4) + ($volumeToMarketCap * 0.3) + (50 * 0.3);
    }
    
    private function calculateFundamentalScore($liquidityScore, $marketHealth, $athDistance) {
        return ($liquidityScore * 0.4) + ($marketHealth * 0.3) + ($athDistance * 0.3);
    }
    
    private function calculateTechnicalScore($rsi, $macd, $trendStrength, $volatility) {
        $rsiScore = $rsi['value'] > 30 && $rsi['value'] < 70 ? 80 : 40;
        $macdScore = $macd['trend'] === 'bullish' ? 80 : 40;
        $trendScore = $trendStrength * 100;
        $volatilityScore = $volatility < 80 ? 80 : 40;
        
        return ($rsiScore * 0.25) + ($macdScore * 0.25) + ($trendScore * 0.3) + ($volatilityScore * 0.2);
    }
    
    // ==================== ترکیب نتایج و تولید سیگنال ====================
    private function calculateCompositeScore($technical, $fundamental) {
        $techScore = $technical['technical_score'] * TECHNICAL_WEIGHT;
        $fundScore = $fundamental['fundamental_score'] * FUNDAMENTAL_WEIGHT;
        
        return min(100, max(0, ($techScore + $fundScore)));
    }
    
    private function generateRecommendation($score, $trendStrength) {
        if ($score >= 80 && $trendStrength >= 0.7) return 'strong_buy';
        if ($score >= 65 && $trendStrength >= 0.5) return 'buy';
        if ($score >= 50 && $trendStrength >= 0.3) return 'weak_buy';
        if ($score <= 20 && $trendStrength <= -0.7) return 'strong_sell';
        if ($score <= 35 && $trendStrength <= -0.5) return 'sell';
        if ($score <= 45 && $trendStrength <= -0.3) return 'weak_sell';
        return 'neutral';
    }
    
    private function calculateRisk($score, $volatility) {
        $baseRisk = (100 - $score) / 100;
        $volatilityAdjusted = $baseRisk * (1 + ($volatility / 100));
        return min(0.5, max(0.05, $volatilityAdjusted));
    }
    
    // ==================== ذخیره نتایج در حافظه ====================
    private function saveAnalysisResults($analysis) {
        $this->analysisResults = $analysis;
    }
    
    // ==================== محاسبه نقاط ورود و خروج ====================
    private function calculateStopLoss($entry, $risk, $volatility) {
        $volatilityFactor = 1 + ($volatility / 100);
        return $entry * (1 - ($risk * 0.8 * $volatilityFactor));
    }
    
    private function calculateTakeProfit($entry, $trendStrength) {
        $profitFactor = 1 + (abs($trendStrength) * 2);
        return $entry * (1 + (0.04 * $profitFactor));
    }
    
    // ==================== اجرای اصلی سیستم ====================
    public function run() {
        echo "Starting cryptocurrency analysis...\n";
        
        $cryptoData = $this->fetchCryptoData();
        if (empty($cryptoData)) {
            echo "No crypto data received. Exiting.\n";
            return;
        }
        
        $analysis = [];
        foreach ($cryptoData as $crypto) {
            $symbol = strtoupper($crypto['symbol']);
            
            $technical = $this->advancedTechnicalAnalysis($crypto);
            $fundamental = $this->fundamentalAnalysis($crypto);
            
            $compositeScore = $this->calculateCompositeScore($technical, $fundamental);
            
            $analysis[$symbol] = [
                'name' => $crypto['name'],
                'price' => $crypto['current_price'],
                'technical' => $technical,
                'fundamental' => $fundamental,
                'composite_score' => $compositeScore,
                'recommendation' => $this->generateRecommendation($compositeScore, $technical['trend_strength']),
                'risk' => $this->calculateRisk($compositeScore, $technical['volatility'])
            ];
        }
        
        $this->saveAnalysisResults($analysis);
        $this->displayResults($analysis);
        
        echo "Analysis completed. " . count($analysis) . " cryptocurrencies analyzed.\n";
        echo "Next update in 30 minutes...\n";
    }
    
    // ==================== نمایش نتایج ====================
    private function displayResults($analysis) {
        echo "\n=== CRYPTO SIGNAL ANALYSIS RESULTS ===\n\n";
        
        $strongBuy = $buy = $weakBuy = $neutral = $weakSell = $sell = $strongSell = 0;
        
        foreach ($analysis as $symbol => $data) {
            if ($data['recommendation'] !== 'neutral') {
                $entry = $data['price'];
                $stopLoss = $this->calculateStopLoss($entry, $data['risk'], $data['technical']['volatility']);
                $takeProfit = $this->calculateTakeProfit($entry, $data['technical']['trend_strength']);
                
                echo sprintf("%-8s %-20s %-12s %-10s Entry: $%.2f | SL: $%.2f | TP: $%.2f | Risk: %.1f%% | Score: %.1f\n",
                    $symbol,
                    substr($data['name'], 0, 20),
                    $data['recommendation'],
                    '$' . number_format($entry, 2),
                    $entry,
                    $stopLoss,
                    $takeProfit,
                    $data['risk'] * 100,
                    $data['composite_score']
                );
                
                // شمارش سیگنال‌ها
                switch ($data['recommendation']) {
                    case 'strong_buy': $strongBuy++; break;
                    case 'buy': $buy++; break;
                    case 'weak_buy': $weakBuy++; break;
                    case 'weak_sell': $weakSell++; break;
                    case 'sell': $sell++; break;
                    case 'strong_sell': $strongSell++; break;
                    default: $neutral++;
                }
            }
        }
        
        echo "\n=== SUMMARY ===\n";
        echo "Strong Buy: $strongBuy | Buy: $buy | Weak Buy: $weakBuy\n";
        echo "Strong Sell: $strongSell | Sell: $sell | Weak Sell: $weakSell\n";
        echo "Neutral: " . (count($analysis) - ($strongBuy + $buy + $weakBuy + $weakSell + $sell + $strongSell)) . "\n";
        echo "Total Signals: " . count($analysis) . "\n";
    }
    
    // ==================== توابع کمکی ====================
    private function checkDivergence($prices, $currentRSI) {
        $lastPrices = array_slice($prices, -14);
        $priceTrend = $this->calculateTrendStrength($lastPrices);
        $rsiTrend = $currentRSI > 50 ? 'bullish' : 'bearish';
        
        if (($priceTrend > 0.6 && $rsiTrend === 'bearish') || 
            ($priceTrend < -0.6 && $rsiTrend === 'bullish')) {
            return 'divergence_detected';
        }
        return 'no_divergence';
    }

    private function determineMACDTrend($macdLine, $signalLine) {
        $lastMacd = end($macdLine);
        $lastSignal = end($signalLine);
        $prevMacd = $macdLine[count($macdLine) - 2] ?? 0;
        $prevSignal = $signalLine[count($signalLine) - 2] ?? 0;

        if ($lastMacd > $lastSignal && $lastMacd > 0) {
            return 'strong_bullish';
        } elseif ($lastMacd > $lastSignal) {
            return 'bullish';
        } elseif ($lastMacd < $lastSignal && $lastMacd < 0) {
            return 'strong_bearish';
        } else {
            return 'bearish';
        }
    }

    private function getMACDSignal($macdLine, $signalLine) {
        $lastMacd = end($macdLine);
        $lastSignal = end($signalLine);
        $prevMacd = $macdLine[count($macdLine) - 2] ?? 0;
        $prevSignal = $signalLine[count($signalLine) - 2] ?? 0;

        if ($lastMacd > $lastSignal && $prevMacd <= $prevSignal) {
            return 'buy_signal';
        } elseif ($lastMacd < $lastSignal && $prevMacd >= $prevSignal) {
            return 'sell_signal';
        }
        return 'no_signal';
    }

    private function calculateRSITrend($prices, $currentRSI) {
        $lastPrices = array_slice($prices, -14);
        $priceChange = (end($lastPrices) - reset($lastPrices)) / reset($lastPrices) * 100;
        
        if ($currentRSI > 70 && $priceChange > 5) {
            return 'overbought_bullish';
        } elseif ($currentRSI > 70) {
            return 'overbought';
        } elseif ($currentRSI < 30 && $priceChange < -5) {
            return 'oversold_bearish';
        } elseif ($currentRSI < 30) {
            return 'oversold';
        } elseif ($currentRSI > 50) {
            return 'bullish';
        } else {
            return 'bearish';
        }
    }

    private function analyzeCandlePatterns($prices) {
        $patterns = [];
        $count = count($prices);
        
        if ($count < 3) return $patterns;

        for ($i = 2; $i < $count; $i++) {
            $current = $prices[$i];
            $prev = $prices[$i - 1];
            $prev2 = $prices[$i - 2];

            if (abs($current - $prev) > abs($prev - $prev2) * 0.7) {
                if ($current > $prev && $current > $prev2) {
                    $patterns[] = 'bullish_pinbar';
                } elseif ($current < $prev && $current < $prev2) {
                    $patterns[] = 'bearish_pinbar';
                }
            }

            if (($current > $prev && $prev < $prev2) || ($current < $prev && $prev > $prev2)) {
                $patterns[] = 'engulfing';
            }
        }

        return array_slice(array_unique($patterns), 0, 3);
    }

    // ==================== اجرای خودکار سیستم ====================
    public function startAutoAnalysis() {
        while (true) {
            $this->run();
            
            // انتظار 30 دقیقه
            sleep(UPDATE_INTERVAL);
        }
    }
    
    // ==================== دریافت نتایج برای نمایش وب ====================
    public function getResults() {
        return $this->analysisResults;
    }
}

// ==================== اجرای برنامه ====================
function main() {
    try {
        $signalSystem = new AdvancedCryptoSignalSystem();
        
        // بررسی اگر از طریق CLI اجرا شده
        if (php_sapi_name() === 'cli') {
            echo "Cryptocurrency Signal System Started (Manual Mode)\n";
            echo "Running in auto mode (30 minute intervals)\n";
            echo "Press Ctrl+C to stop\n\n";
            
            $signalSystem->startAutoAnalysis();
        } else {
            // اجرای دستی از طریق وب
            $signalSystem->run();
            return $signalSystem->getResults();
        }
        
    } catch (Exception $e) {
        error_log("System error: " . $e->getMessage());
        echo "Error: " . $e->getMessage();
        return [];
    }
}

// ==================== نمایش نتایج در وب ====================
function displayWebResults($results) {
    if (empty($results)) {
        echo "<p>No analysis results available. Please run the analysis first.</p>";
        return;
    }
    
    echo "<div style='font-family: Arial, sans-serif; max-width: 1200px; margin: 0 auto;'>";
    echo "<h2 style='text-align: center; color: #2c3e50;'>Cryptocurrency Signal Analysis</h2>";
    
    $signalCounts = [
        'strong_buy' => 0, 'buy' => 0, 'weak_buy' => 0,
        'strong_sell' => 0, 'sell' => 0, 'weak_sell' => 0, 'neutral' => 0
    ];
    
    foreach ($results as $data) {
        $signalCounts[$data['recommendation']]++;
    }
    
    echo "<div style='background: #f8f9fa; padding: 20px; border-radius: 10px; margin-bottom: 20px;'>";
    echo "<h3>Summary</h3>";
    echo "<p>Total Analyzed: " . count($results) . " cryptocurrencies</p>";
    echo "<p>Strong Buy: {$signalCounts['strong_buy']} | Buy: {$signalCounts['buy']} | Weak Buy: {$signalCounts['weak_buy']}</p>";
    echo "<p>Strong Sell: {$signalCounts['strong_sell']} | Sell: {$signalCounts['sell']} | Weak Sell: {$signalCounts['weak_sell']}</p>";
    echo "<p>Neutral: {$signalCounts['neutral']}</p>";
    echo "</div>";
    
    echo "<table border='1' cellpadding='8' cellspacing='0' style='width: 100%; border-collapse: collapse;'>";
    echo "<tr style='background: #34495e; color: white;'>
            <th>Symbol</th>
            <th>Name</th>
            <th>Signal</th>
            <th>Price</th>
            <th>Entry</th>
            <th>Stop Loss</th>
            <th>Take Profit</th>
            <th>Risk</th>
            <th>Score</th>
        </tr>";
    
    $signalSystem = new AdvancedCryptoSignalSystem();
    
    foreach ($results as $symbol => $data) {
        if ($data['recommendation'] !== 'neutral') {
            $entry = $data['price'];
            $stopLoss = $signalSystem->calculateStopLoss($entry, $data['risk'], $data['technical']['volatility']);
            $takeProfit = $signalSystem->calculateTakeProfit($entry, $data['technical']['trend_strength']);
            
            $signalColor = match($data['recommendation']) {
                'strong_buy' => '#27ae60',
                'buy' => '#2ecc71',
                'weak_buy' => '#3498db',
                'weak_sell' => '#e67e22',
                'sell' => '#e74c3c',
                'strong_sell' => '#c0392b',
                default => '#95a5a6'
            };
            
            echo "<tr style='background: #ecf0f1;'>
                <td><strong>{$symbol}</strong></td>
                <td>{$data['name']}</td>
                <td style='color: {$signalColor}; font-weight: bold;'>{$data['recommendation']}</td>
                <td>$" . number_format($data['price'], 2) . "</td>
                <td>$" . number_format($entry, 2) . "</td>
                <td>$" . number_format($stopLoss, 2) . "</td>
                <td>$" . number_format($takeProfit, 2) . "</td>
                <td>" . number_format($data['risk'] * 100, 1) . "%</td>
                <td>" . number_format($data['composite_score'], 1) . "</td>
            </tr>";
        }
    }
    
    echo "</table>";
    echo "</div>";
}

// اجرای اصلی
if (php_sapi_name() === 'cli') {
    main();
} else {
    $results = main();
    echo "<!DOCTYPE html><html><head><title>Crypto Signal System</title><meta charset='utf-8'></head><body>";
    displayWebResults($results);
    echo "</body></html>";
}

?>

