<?php
// Halal/Haram Stock Checker based on Shariah Compliance

class HalalChecker {
    
    // Haram keywords in company name or symbol
    private static $haramKeywords = [
        // Banking - Riba
        'bank', 'banking', 'finance corp', 'financial services',
        'credit', 'loan', 'mortgage', 'insurance',
        
        // Alcohol & Beverages
        'wine', 'brewery', 'beer', 'liquor', 'spirits', 'alcohol',
        'beverage', 'distillery', 'champagne',
        
        // Tobacco
        'tobacco', 'cigarette', 'cigar', 'rokok',
        
        // Gaming & Gambling
        'casino', 'gaming', 'lottery', 'betting', 'poker',
        
        // Entertainment (Adult)
        'entertainment', 'media', 'hotel', 'resort',
        
        // Pork
        'pork', 'pig', 'swine',
        
        // Weapons
        'defense', 'military', 'weapon', 'aerospace'
    ];
    
    // Halal-friendly keywords
    private static $halalKeywords = [
        'technology', 'software', 'pharmaceutical', 'healthcare',
        'food', 'retail', 'e-commerce', 'logistics', 'transportation',
        'renewable', 'solar', 'energy', 'telecom', 'mining',
        'construction', 'property', 'plantation', 'agriculture',
        'syariah', 'islamic', 'halal'
    ];
    
    // Specific haram companies (hardcoded list)
    private static $haramCompanies = [
        // Banks (conventional)
        'BCA', 'BRI', 'BNI', 'MANDIRI', 'CIMB', 'DANAMON', 'BTPN',
        'MEGA', 'MAYBANK', 'PANIN', 'PERMATA',
        
        // Tobacco
        'HMSP', 'GGRM', 'WIIM', 'RMBA', // Indonesian tobacco
        'PM', 'MO', 'BTI', // Philip Morris, Altria, British American Tobacco
        
        // Alcohol
        'TAP', 'BUD', 'DEO', 'LVMH',
        
        // Gaming
        'WYNN', 'LVS', 'MGM', 'MLCO',
        
        // Adult Entertainment
        // (add if needed)
    ];
    
    // Specific halal companies (Syariah-compliant)
    private static $halalCompanies = [
        // Islamic Banks
        'BSI', 'BRIS', 'BTPN SYARIAH', 'MUAMALAT',
        
        // Technology
        'GOTO', 'BUKA', 'EMTK', 'MCAS',
        
        // Pharmaceutical
        'KAEF', 'KLBF', 'SIDO', 'PYFA', 'INAF',
        
        // Retail & Consumer
        'ACES', 'MAPI', 'ERAA', 'LPPF',
        
        // Plantation & Agriculture
        'AALI', 'LSIP', 'SIMP', 'SGRO'
    ];
    
    public static function checkStock($symbol, $name) {
        $symbol = strtoupper(trim($symbol));
        $name = strtoupper(trim($name));
        $fullText = "$symbol $name";
        
        // 1. Check if in hardcoded HALAL list
        foreach (self::$halalCompanies as $halal) {
            if (stripos($fullText, $halal) !== false) {
                return [
                    'status' => 'HALAL',
                    'reason' => 'Syariah-compliant business',
                    'confidence' => 'HIGH'
                ];
            }
        }
        
        // 2. Check if in hardcoded HARAM list
        foreach (self::$haramCompanies as $haram) {
            if (stripos($fullText, $haram) !== false) {
                return [
                    'status' => 'HARAM',
                    'reason' => 'Non-halal business sector',
                    'confidence' => 'HIGH'
                ];
            }
        }
        
        // 3. Check for HARAM keywords
        foreach (self::$haramKeywords as $keyword) {
            if (stripos($fullText, $keyword) !== false) {
                // Exception: "Syariah" or "Islamic" + "Bank" is allowed
                if (stripos($fullText, 'SYARIAH') !== false || 
                    stripos($fullText, 'ISLAMIC') !== false) {
                    continue;
                }
                
                return [
                    'status' => 'HARAM',
                    'reason' => "Contains non-halal sector: $keyword",
                    'confidence' => 'MEDIUM'
                ];
            }
        }
        
        // 4. Check for HALAL keywords
        $halalCount = 0;
        foreach (self::$halalKeywords as $keyword) {
            if (stripos($fullText, $keyword) !== false) {
                $halalCount++;
            }
        }
        
        if ($halalCount > 0) {
            return [
                'status' => 'HALAL',
                'reason' => 'Halal-friendly business sector',
                'confidence' => 'MEDIUM'
            ];
        }
        
        // 5. Unknown / Need research
        return [
            'status' => 'SYUBHAT',
            'reason' => 'Requires further research',
            'confidence' => 'LOW'
        ];
    }
}

// Test if called directly
if (basename(__FILE__) == basename($_SERVER['PHP_SELF'])) {
    header('Content-Type: text/html; charset=UTF-8');
    echo "<style>body{font-family:Arial;background:#0b0e11;color:#eaecef;padding:20px;}
          .halal{color:#0ECB81;font-weight:bold;}
          .haram{color:#F6465D;font-weight:bold;}
          .syubhat{color:#F0B90B;font-weight:bold;}
          table{border-collapse:collapse;width:100%;margin:20px 0;}
          th,td{border:1px solid #2b3139;padding:10px;text-align:left;}
          th{background:#151a21;}</style>";
    
    echo "<h2>🕌 Halal/Haram Stock Checker Test</h2>";
    
    $testStocks = [
        ['BCA', 'Bank Central Asia'],
        ['BSI', 'Bank Syariah Indonesia'],
        ['HMSP', 'HM Sampoerna (Tobacco)'],
        ['GOTO', 'GoTo Gojek Tokopedia'],
        ['KLBF', 'Kalbe Farma'],
        ['TLKM', 'Telkom Indonesia'],
        ['UNVR', 'Unilever Indonesia'],
        ['ASII', 'Astra International'],
        ['BBRI', 'Bank Rakyat Indonesia'],
        ['BBCA', 'Bank Central Asia'],
    ];
    
    echo "<table>";
    echo "<tr><th>Symbol</th><th>Name</th><th>Status</th><th>Reason</th><th>Confidence</th></tr>";
    
    foreach ($testStocks as $stock) {
        $result = HalalChecker::checkStock($stock[0], $stock[1]);
        $statusClass = strtolower($result['status']);
        
        echo "<tr>";
        echo "<td><strong>{$stock[0]}</strong></td>";
        echo "<td>{$stock[1]}</td>";
        echo "<td class='$statusClass'>{$result['status']}</td>";
        echo "<td>{$result['reason']}</td>";
        echo "<td>{$result['confidence']}</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    
    echo "<hr><a href='index.html' style='color:#F0B90B;'>← Back to App</a>";
}
?>
