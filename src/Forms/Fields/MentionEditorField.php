<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

/**
 * Single-line input supporting @mentions of people/channels/records.
 * Resolving mentionable entities is a host-app concern wired via
 * mentionableUrl().
 */
class MentionEditorField extends Field
{
    private ?string $mentionableUrl = null;

    public function mentionableUrl(string $url): static
    {
        $clone = clone $this;
        $clone->mentionableUrl = $url;

        return $clone;
    }

    public function getMentionableUrl(): ?string
    {
        return $this->mentionableUrl;
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.mention-editor';
    }

    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules[] = 'string';

        return $rules;
    }
}
