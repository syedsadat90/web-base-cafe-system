<?php
declare(strict_types=1);

function assistant_chat_model(): string
{
    $model = getenv('OLLAMA_MODEL');
    return is_string($model) && trim($model) !== '' ? trim($model) : 'llama3.2:3b';
}

function assistant_chat_error_message(int $status, string $model, bool $connectionFailed = false): string
{
    if ($connectionFailed) {
        return 'Could not connect to Ollama at http://127.0.0.1:11434. Start Ollama locally and try again.';
    }

    if ($status === 404) {
        return sprintf(
            'The Ollama model is not installed. Run `ollama pull %s` in a terminal, then try again.',
            $model
        );
    }

    return sprintf(
        'Ollama returned HTTP %d. Check that Ollama is running locally and the model `%s` is available, then try again.',
        $status,
        $model
    );
}
