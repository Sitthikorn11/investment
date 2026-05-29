<?php

namespace App\Services;

class SentimentAnalyzer
{
    protected array $positiveWords = [
        'surge', 'bull', 'bullish', 'jump', 'rise', 'rally', 'approve', 'adopt', 'adoption', 'gain',
        'up', 'high', 'breakout', 'moon', 'pump', 'growth', 'record', 'soar', 'buy', 'win', 'positive'
    ];

    protected array $negativeWords = [
        'crash', 'bear', 'bearish', 'drop', 'fall', 'plunge', 'ban', 'reject', 'rejection', 'loss',
        'down', 'low', 'breakdown', 'dump', 'decline', 'hack', 'scam', 'sell', 'lose', 'negative', 'fear', 'lawsuit'
    ];

    /**
     * Analyze a text string and return a score and label
     * 
     * @param string $text
     * @return array ['score' => float, 'label' => string]
     */
    public function analyze(string $text): array
    {
        $text = strtolower($text);
        // Remove punctuation
        $text = preg_replace('/[^a-z0-9\s]/', '', $text);
        $words = explode(' ', $text);

        $score = 0;
        $wordCount = count($words);
        
        if ($wordCount === 0) {
            return ['score' => 0, 'label' => 'neutral'];
        }

        foreach ($words as $word) {
            if (in_array($word, $this->positiveWords)) {
                $score += 1;
            } elseif (in_array($word, $this->negativeWords)) {
                $score -= 1;
            }
        }

        // Normalize score between -1 and 1
        // (Assuming max 5 sentiment words in a typical headline)
        $normalizedScore = max(-1, min(1, $score / 3));

        if ($normalizedScore >= 0.3) {
            $label = 'bullish';
        } elseif ($normalizedScore <= -0.3) {
            $label = 'bearish';
        } else {
            $label = 'neutral';
        }

        return [
            'score' => $normalizedScore,
            'label' => $label
        ];
    }
}
