<?php namespace App\Mixins;

use App\Dispatchers\Source\FLDispatcher;
use Closure;
use Psr\Http\Message\ResponseInterface;
use SimpleXMLElement;

class FLMixin extends AbstractMixin
{
    public function csrf(): Closure
    {
        return function(ResponseInterface $response): ?string
        {
            /** @var FLDispatcher $this */ return $this->dom($response)->querySelector('meta[name=csrf-token]')?->getAttribute('content');
        };
    }

    public function catalog(): Closure
    {
        return function(ResponseInterface $response): ?true
        {
            /** @var FLDispatcher $this */ foreach($this->dom($response)->querySelectorAll('div[id^=project-item]') as $card)
            {
                if(!preg_match('/^project-item(\d+)$/', $card->id, $im)) continue; $project_id = (int) $im[1];

                if(!$link = $card->querySelector('a#prj_name_'.$project_id)) continue;

                $href = (string) $link->getAttribute('href');
                $title = $this->clean($link->textContent);
                $budget = $this->clean($card->querySelector('.b-post__price')?->textContent);
                $description = $this->clean($card->querySelector('.b-post__txt')?->textContent) ?? '';

                $this->upsert[$project_id] = [
                    'project_id' => $project_id,
                    'hash' => $this->hash($title, $budget, $description),
                    'title' => $title,
                    'link' => str_starts_with($href, 'http') ? $href : 'https://www.fl.ru'.$href,
                    'budget' => $budget,
                    'description' => $description,
                    'published' => false,
                ];
            }

            return $this->upsert ? true : null;
        };
    }

    public function rss(): Closure
    {
        return function(ResponseInterface $response): ?true
        {
            /** @var FLDispatcher $this */

            $pattern = '/('.implode('|', array_map(preg_quote(?, '/'), $this->client->config['filter']['keywords'])).')/iu';

            $xml = simplexml_load_string($response->getBody(), SimpleXMLElement::class, LIBXML_NOCDATA);

            foreach($xml->channel->item as $item)
            {
                $link = trim($item->link); if(!preg_match('/\/projects\/(\d+)\//', $link, $m)) continue; $project_id = (int) $m[1];

                $title = $this->clean($item->title); $budget = null;

                if(preg_match('/^(.*?)\s*\(\s*(?:Бюджет:\s*)?([^()]+)\)\s*$/iu', $title, $bm))
                {
                    $title = mb_trim($bm[1]); $budget = mb_trim($bm[2]);
                }

                $description = $this->clean($item->description);

                if(!preg_match($pattern, $title.' '.$description)) continue;

                $this->upsert[$project_id] = [
                    'project_id' => $project_id,
                    'hash' => $this->hash($title, $budget, $description),
                    'title' => $title,
                    'link' => $link,
                    'budget' => $budget,
                    'description' => $description,
                    'published' => false,
                ];
            }

            return $this->upsert ? true : null;
        };
    }

    public function description(): Closure
    {
        return function(ResponseInterface $response): ?string
        {
            /** @var FLDispatcher $this */ foreach($this->dom($response)->querySelectorAll('div[id^=projectp]') as $node)
            {
                if(preg_match('/^projectp\d+$/', $node->id)) return $this->clean(str_replace('<br>', PHP_EOL, $node->innerHTML), true);
            }

            return null;
        };
    }

    public function preview(): Closure
    {
        return function(array $order): ?string
        {
            /** @var FLDispatcher $this */

            if($order['budget'] && preg_match('/^(\d[\d\s]*)\s*(?:₽|руб)/iu', $order['budget'], $bm))
            {
                $amount = (int) preg_replace('/\D+/', '', $bm[1]); if($amount < $this->client->config['criteria']['min_budget']) return null;
            }

            return !$this->stopWords($order['title'].' '.$order['description']) ? $order['link'] : null;
        };
    }
}
