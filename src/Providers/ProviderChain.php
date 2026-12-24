<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Providers;

use Genea\ChurchBookHtr\Services\Env;
use Genea\ChurchBookHtr\Services\Repository;

/**
 * Tries configured HTR providers in order (Vision-LLM first, local Rust/Python fallback).
 */
final class ProviderChain
{
    /** @var array<int, HtrProviderInterface> */
    private array $providers = [];

    public function __construct(array $providers)
    {
        $this->providers = $providers;
    }

    public static function fromSettings(Repository $repo, string $pluginRoot, string $onlyProvider = ''): self
    {
        $envOllamaKey   = Env::get($pluginRoot, 'OLLAMA_API_KEY', '');
        $envOllamaUrl   = Env::get($pluginRoot, 'OLLAMA_BASE_URL', 'http://localhost:11434');
        $envOllamaModel = Env::get($pluginRoot, 'OLLAMA_MODEL', '');
        $envGeminiKey   = Env::get($pluginRoot, 'GEMINI_API_KEY', '');

        $geminiKey  = $repo->getSetting('gemini_api_key', '') ?: $envGeminiKey;
        $geminiMod  = $repo->getSetting('gemini_model', 'gemini-2.0-flash');
        $ollamaUrl  = $repo->getSetting('ollama_url', '') ?: $envOllamaUrl;
        $ollamaMod  = $repo->getSetting('ollama_model', '') ?: $envOllamaModel;
        $ollamaKey  = $repo->getSetting('ollama_api_key', '') ?: $envOllamaKey;

        $defaultPref = ($ollamaKey !== '' && $geminiKey === '') ? 'ollama' : 'gemini';
        $preferred   = $repo->getSetting('preferred_provider', '') ?: $defaultPref;

        $all = [
            'gemini'     => new GeminiVisionProvider($geminiKey, $geminiMod),
            'ollama'     => new OllamaVisionProvider($ollamaUrl, $ollamaMod, $ollamaKey),
            'local_rust' => new LocalRustPythonProvider($pluginRoot),
        ];

        $onlyProvider = trim($onlyProvider);
        if ($onlyProvider !== '' && isset($all[$onlyProvider])) {
            return new self([$all[$onlyProvider]]);
        }

        $order = array_unique([$preferred, 'ollama', 'gemini', 'local_rust']);
        $list = [];
        foreach ($order as $id) {
            if (isset($all[$id])) {
                $list[] = $all[$id];
            }
        }
        return new self($list);
    }

    /**
     * @return array{provider:string, layout_type:string, confidence:float, split_ratio:float, reasoning?:string}
     */
    public function analyzeLayout(string $imagePath, string $language, string $entryType): array
    {
        $errors = [];
        foreach ($this->providers as $p) {
            if (!$p->isConfigured()) {
                continue;
            }
            try {
                $res = $p->analyzeLayout($imagePath, $language, $entryType);
                $res['provider'] = $p->id();
                return $res;
            } catch (\Throwable $e) {
                $errors[] = $p->id() . ': ' . $e->getMessage();
            }
        }
        $info = @getimagesize($imagePath);
        $ratio = ($info && ($info[1] ?? 0) > 0) ? ($info[0] / $info[1]) : 1.0;
        if ($ratio >= 1.28) {
            return [
                'provider'    => 'heuristic',
                'layout_type' => 'double_lr',
                'confidence'  => 0.72,
                'split_ratio' => 0.5,
                'reasoning'   => 'Querformat (' . round($ratio, 2) . ') deutet auf Doppelseite hin. ' . implode(' | ', $errors),
            ];
        }
        return [
            'provider'    => 'heuristic',
            'layout_type' => 'single',
            'confidence'  => 0.55,
            'split_ratio' => 0.5,
            'reasoning'   => implode(' | ', $errors),
        ];
    }

    /**
     * @return array{provider:string, blocks:array<int, array<string, mixed>>, errors:array<int, string>}
     */
    public function recognizePage(
        string $imagePath,
        string $language,
        string $entryType,
        string $layoutType,
        float $splitRatio = 0.5,
        array $examples = []
    ): array {
        $errors = [];
        foreach ($this->providers as $p) {
            if (!$p->isConfigured()) {
                continue;
            }
            try {
                $res = $p->recognizePage($imagePath, $language, $entryType, $layoutType, $splitRatio, $examples);
                return [
                    'provider' => $p->id(),
                    'blocks'   => $res['blocks'] ?? [],
                    'errors'   => $errors,
                ];
            } catch (\Throwable $e) {
                $errors[] = $p->id() . ': ' . $e->getMessage();
            }
        }
        return ['provider' => 'none', 'blocks' => [], 'errors' => $errors];
    }
}
