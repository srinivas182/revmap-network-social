<?php

declare(strict_types=1);

/** Plain words for every check without words of its own. What is not here stays as Laravel says it. */
return [
    'required' => 'Please fill this in.', 'required_if' => 'Please fill this in.', 'required_with' => 'Please fill this in.', 'required_without' => 'Please fill this in.', 'required_unless' => 'Please fill this in.', 'filled' => 'Please fill this in.',
    'accepted' => 'Please tick this first.', 'confirmed' => 'The two do not match.',
    'email' => 'Write the whole email address, such as name@example.com.', 'url' => 'Paste the whole address. It starts with https://.',
    'regex' => 'Something here does not fit. Please check it.', 'not_regex' => 'Something here does not fit. Please check it.',
    'in' => 'Choose one from the list.', 'enum' => 'Choose one from the list.', 'exists' => 'Choose one from the list.', 'unique' => 'Somebody uses this already.',
    'integer' => 'Type a whole number.', 'numeric' => 'Type a number.', 'date' => 'Choose a day.', 'date_format' => 'Choose a day or a time.',
    'after' => 'Choose a later day or time.', 'after_or_equal' => 'Choose a later day or time.', 'before' => 'Choose an earlier day or time.', 'before_or_equal' => 'Choose an earlier day or time.',
    'min' => ['string' => 'Write :min letters or more.', 'numeric' => 'Type :min or more.', 'array' => 'Choose :min or more.'],
    'max' => ['string' => 'Write :max letters or fewer.', 'numeric' => 'Type :max or less.', 'array' => 'Choose :max or fewer.', 'file' => 'This file is too big.'],
    'between' => ['numeric' => 'Type a number from :min to :max.', 'string' => 'Write :min to :max letters.'],
    'size' => ['string' => 'Write exactly :size letters or numbers.'],
    'file' => 'Choose a file.', 'image' => 'Choose a photo.', 'uploaded' => 'The file did not arrive. Please try again.', 'mimes' => 'Use one of these kinds of file: :values.', 'mimetypes' => 'This kind of file does not fit here.',
];
