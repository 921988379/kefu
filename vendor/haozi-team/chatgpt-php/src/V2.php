<?php

namespace HaoZiTeam\ChatGPT;

use Exception;
use Generator;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7;

class V2
{
    private $baseUrl = 'https://api.openai.com/';

    private $model = 'gpt-5.5';

    private $key;

    private $temperature = 1;

    private $topP = 1;

    private $messages = [];

    private $http;

    public function __construct(
        string $key,
        string $baseUrl = null,
        string $model = null,
        int $temperature = null,
        int $topP = null,
        int $timeout = 360
    ) {
        $this->key = 'Bearer '.$key;
        if ($baseUrl) {
            $this->baseUrl = $baseUrl;
        }
        if ($model) {
            $this->model = $model;
        }
        if ($temperature) {
            $this->temperature = $temperature;
        }
        if ($topP) {
            $this->topP = $topP;
        }

        $this->http = new Client([
            'base_uri' => $this->baseUrl,
            'timeout' => $timeout,
            'stream' => true,
        ]);
    }

    /**
     * 添加消息
     *
     * @param  string  $message
     * @param  string  $role
     *
     * @return void
     */
    public function addMessage($message, string $role = 'user'): void
    {
        $this->messages[] = [
            'role' => $role,
            'content' => $message,
        ];
    }

    /**
     * 发送多模态消息（文字 + 图片URL / data URL）
     *
     * @param string $prompt
     * @param array $images
     * @return void
     */
    public function addMultimodalMessage(string $prompt, array $images = []): void
    {
        $content = [];
        if ($prompt !== '') {
            $content[] = [
                'type' => 'text',
                'text' => $prompt,
            ];
        }

        foreach ($images as $image) {
            if (is_array($image)) {
                $url = $image['url'] ?? $image['image_url'] ?? '';
            } else {
                $url = (string) $image;
            }
            if ($url === '') {
                continue;
            }
            $content[] = [
                'type' => 'image_url',
                'image_url' => [
                    'url' => $url,
                ],
            ];
        }

        $this->addMessage($content ?: $prompt, 'user');
    }

    /**
     * 发送消息
     *
     * @param  string  $prompt
     * @param  string|null  $user
     * @param  bool  $stream
     *
     * @return Generator
     * @throws Exception|GuzzleException
     */
    public function ask(string $prompt, string $user = null, bool $stream = false, array $images = []): Generator
    {
        // 将消息添加到消息列表中
        if (! empty($images)) {
            $this->addMultimodalMessage($prompt, $images);
        } else {
            $this->addMessage($prompt);
        }

        $data = [
            'model' => $this->model,
            'messages' => $this->messages,
            'stream' => $stream,
            'temperature' => $this->temperature,
            'top_p' => $this->topP,
            'n' => 1,
            'user' => $user ?? 'chatgpt-php',
        ];

        try {
            $response = $this->http->post(
                'v1/chat/completions',
                [
                    'json' => $data,
                    'headers' => [
                        'Authorization' => $this->key,
                    ],
                    'stream' => $stream,
                ]
            );
        } catch (RequestException $e) {
            if ($e->hasResponse()) {
                throw new Exception(Psr7\Message::toString($e->getResponse()));
            } else {
                throw new Exception($e->getMessage());
            }
        }

        $answer = '';

        // 流模式下，返回一个生成器
        if ($stream) {
            $data = $response->getBody();
            while (! $data->eof()) {
                $raw = Psr7\Utils::readLine($data);
                $line = self::formatStreamMessage($raw);
                if (self::checkStreamFields($line)) {
                    $delta = $line['choices'][0]['delta']['content'];
                    $answer .= $delta;
                    $messageId = $line['id'];

                    yield [
                        "answer" => $delta,
                        "id" => $messageId,
                        "model" => $this->model,
                    ];
                }
                unset($raw, $line);
            }
            $this->addMessage($answer, 'assistant');
        } else {
            $data = json_decode($response->getBody()->getContents(), true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new Exception('Response is not json');
            }

            if (! $this->checkFields($data)) {
                throw new Exception('Field missing');
            }

            $answer = $data['choices'][0]['message']['content'];
            $this->addMessage($answer, 'assistant');

            yield [
                'answer' => $answer,
                'id' => $data['id'],
                'model' => $this->model,
                'usage' => $data['usage'],
            ];
        }
    }

    /**
     * 生成图片。返回适合前端 Markdown 渲染的图片链接/内联图片。
     *
     * @param string $prompt
     * @param string|null $model
     * @return array
     * @throws Exception|GuzzleException
     */
    public function generateImage(string $prompt, string $model = null): array
    {
        $data = [
            'model' => $model ?: 'gpt-5.4-mini',
            'prompt' => $prompt,
            'n' => 1,
            'size' => '1024x1024',
        ];

        try {
            $response = $this->http->post(
                'v1/images/generations',
                [
                    'json' => $data,
                    'headers' => [
                        'Authorization' => $this->key,
                    ],
                ]
            );
        } catch (RequestException $e) {
            if ($e->hasResponse()) {
                throw new Exception(Psr7\Message::toString($e->getResponse()));
            }
            throw new Exception($e->getMessage());
        }

        $body = json_decode($response->getBody()->getContents(), true);
        if (json_last_error() !== JSON_ERROR_NONE || empty($body['data'][0])) {
            throw new Exception('Image response is not valid json');
        }

        $item = $body['data'][0];
        if (! empty($item['url'])) {
            return [
                'url' => $item['url'],
                'markdown' => '![]('.$item['url'].')',
                'id' => $body['id'] ?? uniqid('image_', true),
            ];
        }
        if (! empty($item['b64_json'])) {
            $url = 'data:image/png;base64,'.$item['b64_json'];
            return [
                'url' => $url,
                'markdown' => '![]('.$url.')',
                'id' => $body['id'] ?? uniqid('image_', true),
            ];
        }

        throw new Exception('Image response missing url/b64_json');
    }

    /**
     * 检查响应行是否包含必要的字段
     *
     * @param  mixed  $line
     *
     * @return bool
     */
    public function checkFields($line): bool
    {
        return isset($line['choices'][0]['message']['content']) && isset($line['id']) && isset($line['usage']);
    }

    /**
     * 检查流响应行是否包含必要的字段
     *
     * @param  mixed  $line
     *
     * @return bool
     */
    public function checkStreamFields($line): bool
    {
        return isset($line['choices'][0]['delta']['content']) && isset($line['id']);
    }

    /**
     * 格式化流消息为数组
     *
     * @param  string  $line
     *
     * @return mixed
     */
    public function formatStreamMessage(string $line)
    {
        preg_match('/data: (.*)/', $line, $matches);
        if (empty($matches[1])) {
            return false;
        }

        $line = trim($matches[1]);
        if ($line === '[DONE]') {
            return false;
        }

        $data = json_decode($line, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }

        return $data;
    }
}
