<?php

/**
 * This file is part of the POD Mockup Calculator.
 *
 * @copyright 2026 Deichsysteme, Christian Renneberg
 * @license   MIT
 * @link      https://deichsysteme.de
 */

declare(strict_types=1);

namespace Deichsysteme\MockupCalculator\Calibration;

use Closure;
use RuntimeException;

/**
 * Uses the Printful mockup generator (API v2) as a source of scenes.
 *
 * One task renders all requested styles and variants at once, so eight tasks calibrate all scenes of a product.
 * Printful allows about two tasks per minute. The source waits between tasks and retries after a 429 response. No
 * order is placed.
 *
 * Printful fetches the test patterns by URL: $publish stores the PNG file at a public location and returns its URL,
 * $unpublish removes it afterwards.
 *
 * Result keys have the form "<style id>-<variant id>".
 */
final class PrintfulSource implements Source
{
    /**
     * Time of the last task submission as a Unix timestamp with microseconds, or 0.0 before the first one.
     */
    private float $lastPost = 0.0;

    /**
     * Creates a source for one catalog product.
     *
     * @param string                                     $token          Printful API token.
     * @param int                                        $productId      Catalog product ID.
     * @param list<int>                                  $variantIds     Catalog variant IDs to render.
     * @param list<int>                                  $styleIds       Mockup style IDs to render.
     * @param Closure(string $png, string $name): string $publish        Stores PNG data at a public location and
     *                                                                   returns its URL.
     * @param string                                     $placement      Placement of the print on the product.
     * @param null|string                                $technique      Print technique, for example "sublimation".
     *                                                                   Null selects the default technique from the
     *                                                                   catalog.
     * @param null|Closure(string $url): void            $unpublish      Removes a published file again.
     * @param null|Closure(string): void                 $log            Receives progress messages.
     * @param null|Closure(int): void                    $sleep          Replaces sleep(). Receives the number of
     *                                                                   seconds to wait.
     * @param null|string                                $storeId        Store ID, sent as the X-PF-Store-Id header.
     * @param string                                     $baseUrl        Base URL of the Printful API.
     * @param int                                        $pauseSeconds   Minimum time between two task submissions,
     *                                                                   in seconds.
     * @param array<string, string>                      $productOptions Required options of the product, for example
     *                                                                   ['stitch_color' => 'white'].
     */
    public function __construct(
        private string $token,
        private int $productId,
        private array $variantIds,
        private array $styleIds,
        private Closure $publish,
        private string $placement = 'default',
        private ?string $technique = null,
        private ?Closure $unpublish = null,
        private ?Closure $log = null,
        private ?Closure $sleep = null,
        private ?string $storeId = null,
        private string $baseUrl = 'https://api.printful.com',
        private int $pauseSeconds = 31,
        private array $productOptions = [],
    ) {}

    /**
     * Renders a test pattern into all requested styles and variants.
     *
     * The pattern is published, a mockup task is submitted and its results are downloaded. Submission is attempted
     * up to eight times. After a 429 response the source waits 35 seconds. After a 400 response that lists the
     * available style IDs, the request is repeated with the requested styles that are available. After a 400
     * response that separates vertical from horizontal style IDs, it is repeated with the styles that match the
     * orientation of the pattern. A reduced style list is kept for later calls. The published file is removed in
     * every case.
     *
     * @param string $png  Print file (test pattern) as PNG data.
     * @param string $name Name of the test pattern.
     *
     * @return array<string, string> Image data keyed by "<style id>-<variant id>".
     *
     * @throws RuntimeException If Printful cannot be reached, rejects the task, does not accept or finish it, or an
     *                          image cannot be downloaded.
     */
    public function render(string $png, string $name): array
    {
        $url = ($this->publish)($png, $name);
        try {
            $body = ['format' => 'png', 'products' => [[
                'source' => 'catalog',
                'catalog_product_id' => $this->productId,
                'catalog_variant_ids' => $this->variantIds,
                'mockup_style_ids' => $this->styleIds,
                'placements' => [['placement' => $this->placement, 'technique' => $this->technique(), 'layers' => [['type' => 'file', 'url' => $url]]]],
            ]]];
            if ($this->productOptions) {
                $body['products'][0]['product_options'] = array_map(fn (string $name, string $value): array => ['name' => $name, 'value' => $value], array_keys($this->productOptions), $this->productOptions);
            }
            $task = null;
            for ($try = 0; $try < 8 && $task === null; $try++) {
                $this->wait();
                [$status, $json] = $this->request('POST', '/v2/mockup-tasks', $body);
                $this->lastPost = microtime(true);
                if ($status === 429) {
                    $this->say('Printful rate limit reached (429), waiting');
                    $this->pause(35);

                    continue;
                }
                // Not every style fits every variant: restrict to the available styles and retry.
                if ($status === 400 && preg_match('/Available `style_ids` are: ([\d, ]+)/', (string) json_encode($json), $match)) {
                    $available = array_map('intval', array_filter(array_map('trim', explode(',', $match[1]))));
                    $keep = array_values(array_intersect($this->styleIds, $available)) ?: array_slice($available, 0, max(1, count($this->styleIds)));
                    $this->say('Styles adjusted: '.implode(', ', $keep));
                    $this->styleIds = $keep;
                    $body['products'][0]['mockup_style_ids'] = $keep;

                    continue;
                }
                // Vertical and horizontal styles must not be mixed: keep those that match the pattern orientation.
                if ($status === 400 && preg_match('/Vertical mockup style IDs:? ([\d, ]+)\.? *Horizontal mockup style IDs:? ([\d, ]+)/', (string) json_encode($json), $match)) {
                    [$width, $height] = getimagesizefromstring($png) ?: [1, 1];
                    $ids = array_map('intval', array_filter(array_map('trim', explode(',', $match[$height > $width ? 1 : 2]))));
                    $keep = array_values(array_intersect($this->styleIds, $ids)) ?: $ids;
                    $this->say(($height > $width ? 'Vertical' : 'Horizontal').' styles only: '.implode(', ', $keep));
                    $this->styleIds = $keep;
                    $body['products'][0]['mockup_style_ids'] = $keep;

                    continue;
                }
                if ($status >= 300) {
                    throw new RuntimeException("Printful rejected the mockup task ({$status}): ".mb_substr(json_encode($json), 0, 400));
                }
                $task = $json['data'][0]['id'] ?? throw new RuntimeException('Printful did not return a task ID.');
            }
            if ($task === null) {
                throw new RuntimeException('Printful is not accepting mockup tasks at the moment.');
            }

            return $this->collect($task);
        } finally {
            $this->unpublish && ($this->unpublish)($url);
        }
    }

    /**
     * Waits for a task to finish and downloads all of its images.
     *
     * The task is polled every five seconds, up to 240 times (20 minutes).
     *
     * @param int|string $task Task ID.
     *
     * @return array<string, string> Image data keyed by "<style id>-<variant id>".
     *
     * @throws RuntimeException If the task fails, does not finish in time or an image cannot be downloaded.
     */
    private function collect(int|string $task): array
    {
        // Large tasks (many styles and colors) sometimes take Printful more than ten minutes.
        for ($i = 0; $i < 240; $i++) {
            $this->pause(5);
            [, $json] = $this->request('GET', '/v2/mockup-tasks?id='.urlencode((string) $task));
            $data = $json['data'][0] ?? [];
            if (($data['status'] ?? '') === 'failed') {
                throw new RuntimeException('Printful mockup failed: '.json_encode($data['failure_reasons'] ?? []));
            }
            if (($data['status'] ?? '') !== 'completed') {
                continue;
            }
            $result = [];
            foreach ($data['catalog_variant_mockups'] ?? [] as $variant) {
                foreach ($variant['mockups'] ?? [] as $mockup) {
                    $result["{$mockup['style_id']}-{$variant['catalog_variant_id']}"] = $this->download((string) $mockup['mockup_url']);
                }
            }

            return $result;
        }
        throw new RuntimeException("Printful mockup {$task} did not finish.");
    }

    /**
     * Returns the print technique of the product, for example "sublimation".
     *
     * If no technique was given, the default technique of the catalog product is looked up once. If the catalog
     * marks none as default, its first technique is used, and "dtg" if it lists none.
     *
     * @return string
     *
     * @throws RuntimeException If Printful cannot be reached.
     */
    private function technique(): string
    {
        if ($this->technique === null) {
            [, $json] = $this->request('GET', "/v2/catalog-products/{$this->productId}");
            $techniques = $json['data']['techniques'] ?? [];
            $default = array_values(array_filter($techniques, fn (array $t): bool => (bool) ($t['is_default'] ?? false)))[0] ?? $techniques[0] ?? null;
            $this->technique = (string) ($default['key'] ?? 'dtg');
        }

        return $this->technique;
    }

    /**
     * Waits until the minimum time since the last task submission has passed.
     *
     * @return void
     */
    private function wait(): void
    {
        $left = (int) ceil($this->lastPost + $this->pauseSeconds - microtime(true));
        if ($this->lastPost > 0 && $left > 0) {
            $this->pause($left);
        }
    }

    /**
     * Pauses through the injected sleep closure, or through sleep() if there is none.
     *
     * @param int $seconds Number of seconds to wait.
     *
     * @return void
     */
    private function pause(int $seconds): void
    {
        $this->sleep ? ($this->sleep)($seconds) : sleep($seconds);
    }

    /**
     * Passes a progress message to the log closure, if there is one.
     *
     * @param string $message Message to log.
     *
     * @return void
     */
    private function say(string $message): void
    {
        $this->log && ($this->log)($message);
    }

    /**
     * Sends a JSON request to the Printful API.
     *
     * @param string                    $method HTTP method.
     * @param string                    $path   Path below the base URL, including the query string.
     * @param null|array<string, mixed> $body   Request body, sent as JSON. Null sends no body.
     *
     * @return array{0: int, 1: array<string, mixed>} HTTP status code and decoded response. The response is an empty
     *                                                array if it is not valid JSON.
     *
     * @throws RuntimeException If the request fails at the transport level.
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $headers = ['Authorization: Bearer '.$this->token, 'Accept: application/json', 'Content-Type: application/json'];
        if ($this->storeId) {
            $headers[] = 'X-PF-Store-Id: '.$this->storeId;
        }
        $curl = curl_init(rtrim($this->baseUrl, '/').$path);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
        ] + ($body !== null ? [CURLOPT_POSTFIELDS => json_encode($body)] : []));
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($response === false) {
            throw new RuntimeException('Printful is not reachable: '.curl_error($curl));
        }

        return [$status, json_decode((string) $response, true) ?: []];
    }

    /**
     * Downloads a rendered mockup image.
     *
     * @param string $url URL of the image. Redirects are followed.
     *
     * @return string Image data.
     *
     * @throws RuntimeException If the download fails or the server answers with a status code of 300 or higher.
     */
    private function download(string $url): string
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_FOLLOWLOCATION => true]);
        $bytes = curl_exec($curl);
        if ($bytes === false || (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE) >= 300) {
            throw new RuntimeException("Mockup image cannot be downloaded: {$url}");
        }

        return (string) $bytes;
    }
}
