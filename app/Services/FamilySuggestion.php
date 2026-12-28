<?php

namespace App\Services;

use App\Models\FamilyTree;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class FamilySuggestion
{
    public function parse(string $text): array
    {
        if ($url = config('family.endpoint')) {
            try {
                $response = Http::timeout(15)->withoutRedirecting()->withToken((string) config('family.key'))->post($url, [
                    'model' => config('family.model'),
                    'messages' => [
                        ['role' => 'system', 'content' => 'Extract exactly one explicit family relationship. Return only JSON {"source":"full name","kind":"parent|child|spouse","target":"full name"}. Source is kind of target. Use names as written. Return {} for unclear or multiple relationships.'],
                        ['role' => 'user', 'content' => $text],
                    ],
                    'response_format' => ['type' => 'json_object'],
                ]);
            } catch (ConnectionException) {
                $this->unavailable();
            }
            if (! $response->successful()) {
                $this->unavailable();
            }
            $result = json_decode((string) $response->json('choices.0.message.content'), true);
        } else {
            preg_match('/^(.+?) is (?:the )?(father|mother|parent|son|daughter|child|husband|wife|spouse) of (.+?)\.?$/iu', $text, $matches);
            $result = ['source' => $matches[1] ?? null, 'target' => $matches[3] ?? null, 'kind' => match (strtolower($matches[2] ?? '')) {
                'mother','father','parent' => 'parent','son','daughter','child' => 'child',default => 'spouse'
            }];
        }
        $error = ['text' => 'Try a single relationship, such as “Mira is the mother of Arun”.'];
        if (! is_array($result) || ! in_array($result['kind'] ?? null, ['parent', 'child', 'spouse'], true)) {
            throw ValidationException::withMessages($error);
        }
        foreach (['source', 'target'] as $key) {
            $name = $result[$key] ?? null;
            if (! is_string($name) || ! trim($name) || mb_strlen($name) > 150 || ! str_contains(mb_strtolower($text), mb_strtolower($name)) || preg_match('/\s+is\s+/i', $name)) {
                throw ValidationException::withMessages($error);
            }
            $result[$key] = trim($name);
        }

        return [$result['source'], $result['kind'], $result['target']];
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages(['text' => 'The AI service is unavailable. Use the manual editor.']);
    }

    public function matchPerson(FamilyTree $family, string $name): array
    {
        $people = $family->people()->whereRaw('LOWER(name) = LOWER(?)', [$name])->get();
        if ($people->count() > 1) {
            throw ValidationException::withMessages(['text' => 'Several people share this name. Select them manually.']);
        }

        return ['id' => $people->first()?->id, 'name' => $people->first()?->name ?? $name];
    }
}
