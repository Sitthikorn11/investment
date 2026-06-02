<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use App\Models\NewsArticle;
use App\Services\SentimentAnalyzer;

class FetchNewsJob implements ShouldQueue
{
    use Queueable;

    public $timeout = 120; // 2 minutes

    public function __construct()
    {
        //
    }

    public function handle(): void
    {
        Log::info("FetchNewsJob started running.");
        $analyzer = new SentimentAnalyzer();
        
        $feeds = [
            ['url' => 'https://cointelegraph.com/rss', 'source' => 'Cointelegraph'],
            ['url' => 'https://finance.yahoo.com/news/rssindex', 'source' => 'Yahoo Finance']
        ];
        
        $count = 0;
        
        foreach ($feeds as $feed) {
            try {
                $response = Http::withOptions(['verify' => !app()->isLocal()])->timeout(10)->get($feed['url']);
                if (!$response->successful()) continue;

                $xml = simplexml_load_string($response->body());
                if (!$xml) continue;

                $items = [];
                $urls = [];
                
                // Keep only top 10 from each feed to not overload
                $itemCount = 0;
                foreach ($xml->channel->item as $item) {
                    if ($itemCount >= 10) break;
                    $urls[] = (string)$item->link;
                    $items[] = [
                        'title' => (string)$item->title,
                        'url' => (string)$item->link,
                        'pubDate' => (string)$item->pubDate
                    ];
                    $itemCount++;
                }

                // Fetch existing URLs in one query
                $existingUrls = NewsArticle::whereIn('url', $urls)->pluck('url')->toArray();
                
                $newArticles = [];

                foreach ($items as $item) {
                    if (in_array($item['url'], $existingUrls)) continue;

                    $sentiment = $analyzer->analyze($item['title']);
                    
                    try {
                        $publishedAt = Carbon::parse($item['pubDate'])->setTimezone('UTC')->toDateTimeString();
                    } catch (\Exception $e) {
                        $publishedAt = now()->toDateTimeString();
                    }

                    $newArticles[] = [
                        'title' => $item['title'],
                        'url' => $item['url'],
                        'source' => $feed['source'],
                        'published_at' => $publishedAt,
                        'sentiment_score' => $sentiment['score'],
                        'sentiment_label' => $sentiment['label'],
                        'created_at' => now()->toDateTimeString(),
                        'updated_at' => now()->toDateTimeString(),
                    ];
                    $count++;
                }

                if (!empty($newArticles)) {
                    NewsArticle::insert($newArticles);
                }
                
            } catch (\Exception $e) {
                Log::error("Error fetching news from {$feed['source']}: " . $e->getMessage());
            }
        }
        
        Log::info("FetchNewsJob completed successfully. Fetched {$count} new articles.");
    }
}
