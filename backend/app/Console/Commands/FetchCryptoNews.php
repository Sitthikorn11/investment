<?php

namespace App\Console\Commands;

use App\Models\NewsArticle;
use App\Services\SentimentAnalyzer;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class FetchCryptoNews extends Command
{
    protected $signature = 'fetch:news';
    protected $description = 'Fetch latest crypto news from RSS and analyze sentiment';

    public function handle(SentimentAnalyzer $analyzer)
    {
        $this->info('Fetching crypto news from Cointelegraph RSS...');

        // Using Cointelegraph RSS as it's reliable and free
        $rssUrl = 'https://cointelegraph.com/rss';
        
        try {
            $response = Http::withOptions(['verify' => !app()->isLocal()])->timeout(10)->get($rssUrl);
            if (!$response->successful()) {
                $this->error('Failed to fetch RSS feed');
                return;
            }

            $xml = simplexml_load_string($response->body());
            if (!$xml) {
                $this->error('Failed to parse XML');
                return;
            }

            $items = [];
            $urls = [];
            foreach ($xml->channel->item as $item) {
                $urls[] = (string)$item->link;
                $items[] = [
                    'title' => (string)$item->title,
                    'url' => (string)$item->link,
                    'pubDate' => (string)$item->pubDate
                ];
            }

            // Fetch existing URLs in one query
            $existingUrls = NewsArticle::whereIn('url', $urls)->pluck('url')->toArray();
            
            $count = 0;
            $newArticles = [];

            foreach ($items as $item) {
                if (in_array($item['url'], $existingUrls)) continue;

                $sentiment = $analyzer->analyze($item['title']);

                $newArticles[] = [
                    'title' => $item['title'],
                    'url' => $item['url'],
                    'source' => 'Cointelegraph',
                    'published_at' => Carbon::parse($item['pubDate'])->setTimezone('UTC')->toDateTimeString(),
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

            $this->info("Successfully fetched and analyzed {$count} new articles.");

        } catch (\Exception $e) {
            $this->error("Error: " . $e->getMessage());
        }
    }
}
