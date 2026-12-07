<?php
/** Shared colour and occasion tags for Add/Edit/List Wardrobe pages. */
function wardrobeColourOptions(): array
{
    return [
        'Black', 'White', 'Grey', 'Blue', 'Navy', 'Brown',
        'Beige', 'Cream', 'Red', 'Pink', 'Green', 'Yellow',
        'Orange', 'Purple', 'Burgundy', 'Multi-colour'
    ];
}

function wardrobeOccasionOptions(): array
{
    return ['Casual', 'Formal', 'Work', 'Sports', 'Party'];
}

function wardrobeTagEsc($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Read both old single values and new comma-separated values. */
function wardrobeSplitTags($value): array
{
    if (!is_string($value) || trim($value) === '') {
        return [];
    }
    return array_values(array_filter(array_map('trim', explode(',', $value)),
        static fn($tag) => $tag !== ''));
}

function wardrobeHasTag(array $selected, string $candidate): bool
{
    foreach ($selected as $tag) {
        if (strtolower($tag) === strtolower($candidate)) {
            return true;
        }
    }
    return false;
}

function wardrobeCustomColours(array $selected): string
{
    $known = wardrobeColourOptions();
    $custom = [];
    foreach ($selected as $tag) {
        if (!wardrobeHasTag($known, $tag)) {
            $custom[] = $tag;
        }
    }
    return implode(', ', $custom);
}

function wardrobeCollectColours($options, $custom, array &$errors): array
{
    if (!is_array($options) || !is_string($custom)) {
        $errors[] = 'Invalid colour selection.';
        return [];
    }

    $selected = [];
    $allowed = wardrobeColourOptions();
    foreach ($options as $choice) {
        if (!is_string($choice) || !in_array($choice, $allowed, true)) {
            $errors[] = 'Please select valid colour tags.';
            return [];
        }
        if (!wardrobeHasTag($selected, $choice)) {
            $selected[] = $choice;
        }
    }

    if (strlen($custom) > 150) {
        $errors[] = 'Custom colours are too long.';
        return $selected;
    }

    foreach (wardrobeSplitTags($custom) as $tag) {
        if (strlen($tag) > 30 || !preg_match("/^[\p{L}\p{N}][\p{L}\p{N} ()\/&'-]*$/u", $tag)) {
            $errors[] = 'Use short colour names with letters, numbers, spaces or hyphens.';
            return $selected;
        }
        if (!wardrobeHasTag($selected, $tag)) {
            $selected[] = $tag;
        }
    }

    if (count($selected) > 8 || strlen(implode(',', $selected)) > 150) {
        $errors[] = 'Choose no more than 8 colours (150 characters total).';
    }
    return $selected;
}

function wardrobeCollectOccasions($options, array &$errors): array
{
    if (!is_array($options)) {
        $errors[] = 'Invalid occasion selection.';
        return [];
    }
    $allowed = wardrobeOccasionOptions();
    $selected = [];
    foreach ($options as $choice) {
        if (!is_string($choice) || !in_array($choice, $allowed, true)) {
            $errors[] = 'Please select valid occasion tags.';
            return [];
        }
        if (!in_array($choice, $selected, true)) {
            $selected[] = $choice;
        }
    }
    return $selected;
}
