<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\NewsArticle;
use App\Services\SentimentAnalyzer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

echo "Fetching crypto news from Cointelegraph RSS...\n";

$rssUrl = 'https://cointelegraph.com/rss';
$analyzer = new SentimentAnalyzer();

try {
    $response = Http::withoutVerifying()->timeout(10)->get($rssUrl);
    if (!$response->successful()) {
        echo "Failed to fetch RSS feed\n";
        exit(1);
    }

    $xml = simplexml_load_string($response->body());
    if (!$xml) {
        echo "Failed to parse XML\n";
        exit(1);
    }

    $count = 0;
    foreach ($xml->channel->item as $item) {
        $title = (string)$item->title;
        $url = (string)$item->link;
        $pubDate = (string)$item->pubDate;
        
        if (NewsArticle::where('url', $url)->exists()) {
            continue;
        }

        $sentiment = $analyzer->analyze($title);

        NewsArticle::create([
            'title' => $title,
            'url' => $url,
            'source' => 'Cointelegraph',
            'published_at' => Carbon::parse($pubDate)->setTimezone('UTC'),
            'sentiment_score' => $sentiment['score'],
            'sentiment_label' => $sentiment['label'],
        ]);
        
        $count++;
    }

    echo "Successfully fetched and analyzed {$count} new articles.\n";

} catch (\Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
