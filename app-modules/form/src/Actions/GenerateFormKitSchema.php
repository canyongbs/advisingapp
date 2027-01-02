<?php

/*
<COPYRIGHT>

    Copyright © 2016-2027, Canyon GBS Inc. All rights reserved.

    Advising App® is licensed under the Elastic License 2.0. For more details,
    see https://github.com/canyongbs/advisingapp/blob/main/LICENSE.

    Notice:

    - You may not provide the software to third parties as a hosted or managed
      service, where the service provides users with access to any substantial set of
      the features or functionality of the software.
    - You may not move, change, disable, or circumvent the license key functionality
      in the software, and you may not remove or obscure any functionality in the
      software that is protected by the license key.
    - You may not alter, remove, or obscure any licensing, copyright, or other notices
      of the licensor in the software. Any use of the licensor’s trademarks is subject
      to applicable law.
    - Canyon GBS Inc. respects the intellectual property rights of others and expects the
      same in return. Canyon GBS® and Advising App® are registered trademarks of
      Canyon GBS Inc., and we are committed to enforcing and protecting our trademarks
      vigorously.
    - The software solution, including services, infrastructure, and code, is offered as a
      Software as a Service (SaaS) by Canyon GBS Inc.
    - Use of this software implies agreement to the license terms and conditions as stated
      in the Elastic License 2.0.

    For more information or inquiries please visit our website at
    https://www.canyongbs.com or contact us via email at legal@canyongbs.com.

</COPYRIGHT>
*/

namespace AdvisingApp\Form\Actions;

use AdvisingApp\Form\Models\Submissible;
use AdvisingApp\Form\Models\SubmissibleField;
use AdvisingApp\Form\Models\SubmissibleStep;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\StudentDataModel\Models\Student;
use Illuminate\Database\Eloquent\Collection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class GenerateFormKitSchema
{
    protected Student | Prospect | null $author = null;

    public function withAuthor(Student | Prospect | null $author): static
    {
        $this->author = $author;

        return $this;
    }

    public function getAuthor(): Student | Prospect | null
    {
        return $this->author;
    }

    public function __invoke(Submissible $submissible): array
    {
        return [
            '$cmp' => 'FormKit',
            'props' => [
                'type' => 'form',
                'id' => 'form',
                'onSubmit' => '$submitForm',
                'onSubmitRaw' => '$preparePasswordSubmit',
                'plugins' => '$plugins',
                'actions' => false,
            ],
            'children' => $this->generateContent($submissible),
        ];
    }

    /**
     * @param Collection<array-key, SubmissibleField>|null $fields
     */
    public function content(array $blocks, array $content, Submissible|SubmissibleStep $submissible, ?Collection $fields = null): array
    {
        $actualSubmissible = $submissible instanceof SubmissibleStep ? $submissible->submissible : $submissible;

        return array_map(
            fn (array $component): array | string => match ($component['type'] ?? null) {
                'bulletList' => ['$el' => 'ul', 'children' => $this->content($blocks, $component['content'] ?? [], $submissible, $fields)],
                'grid' => $this->grid($blocks, $component, $fields, $submissible),
                'gridColumn' => ['$el' => 'div', 'children' => $this->content($blocks, $component['content'] ?? [], $submissible, $fields), 'attrs' => ['class' => ['grid-col' => true]]],
                'heading' => ['$el' => "h{$component['attrs']['level']}", 'children' => $this->content($blocks, $component['content'] ?? [], $submissible, $fields)],
                'horizontalRule' => ['$el' => 'hr'],
                'listItem' => ['$el' => 'li', 'children' => $this->content($blocks, $component['content'] ?? [], $submissible, $fields)],
                'orderedList' => ['$el' => 'ol', 'children' => $this->content($blocks, $component['content'] ?? [], $submissible, $fields)],
                'paragraph' => ['$el' => 'p', 'children' => $this->content($blocks, $component['content'] ?? [], $submissible, $fields)],
                'small' => ['$el' => 'small', 'children' => $this->content($blocks, $component['content'] ?? [], $submissible, $fields)],
                'text' => $this->text($component),
                'image' => $this->getImageSrc($component, $submissible),
                'customBlock' => ($field = ($fields[$component['attrs']['config']['fieldId'] ?? ''] ?? null)) ? (isset($blocks[$component['attrs']['id']]) ? $blocks[$component['attrs']['id']]::getFormKitSchema($field, $actualSubmissible, $this->author) : []) : [],
                default => [],
            },
            $content,
        );
    }

    /**
     * @param Collection<array-key, SubmissibleField>|null $fields
     */
    public function grid(array $blocks, array $component, ?Collection $fields, Submissible|SubmissibleStep $submissible): array
    {
        $children = $component['content'] ?? [];

        $dataCols = $component['attrs']['data-cols'] ?? '2';
        $fromBreakpoint = $component['attrs']['data-from-breakpoint'] ?? 'lg';

        $colSpans = array_map(
            fn (array $child): int => (int) ($child['attrs']['data-col-span'] ?? 1),
            $children,
        );
        $isAsymmetric = count(array_unique($colSpans)) > 1;

        if ($isAsymmetric && $dataCols === '3') {
            $cssClass = $colSpans[0] < $colSpans[1]
                ? 'asymetric-grid-left-thirds'
                : 'asymetric-grid-right-thirds';
        } elseif ($isAsymmetric && $dataCols === '4') {
            $cssClass = $colSpans[0] < $colSpans[1]
                ? 'asymetric-grid-left-fourths'
                : 'asymetric-grid-right-fourths';
        } elseif ($fromBreakpoint === 'default') {
            $cssClass = 'fixed-grid-' . $dataCols;
        } else {
            $cssClass = 'responsive-grid-' . $dataCols;
        }

        return [
            '$el' => 'div',
            'attrs' => [
                'class' => [
                    $cssClass => true,
                ],
            ],
            'children' => $this->content($blocks, $children, $submissible, $fields),
        ];
    }

    public function text(array $component): array | string
    {
        if (filled($component['marks'] ?? [])) {
            return array_reduce(
                $component['marks'],
                fn (array | string $text, array $mark): array | string => match ($mark['type']) {
                    'bold' => [
                        '$el' => 'strong',
                        'children' => $component['text'],
                    ],
                    'italic' => [
                        '$el' => 'em',
                        'children' => $component['text'],
                    ],
                    'link' => [
                        '$el' => 'a',
                        'attrs' => [
                            'href' => $mark['attrs']['href'] ?? null,
                            'target' => $mark['attrs']['target'] ?? null,
                        ],
                        'children' => $component['text'],
                    ],
                    'small' => [
                        '$el' => 'small',
                        'children' => $component['text'],
                    ],
                    default => $text,
                },
                $component['text'],
            );
        }

        return $component['text'];
    }

    public function wizardContent(array $blocks, Submissible $submissible): array
    {
        return [
            [
                '$el' => 'div',
                'attrs' => [
                    'class' => 'form-body',
                ],
                'children' => [
                    ...$submissible->steps->map(fn (SubmissibleStep $step): array => [
                        '$el' => 'section',
                        'attrs' => [
                            'style' => [
                                'if' => '$activeStep !== "' . $step->label . '"',
                                'then' => 'display: none;',
                            ],
                        ],
                        'children' => [
                            [
                                '$el' => 'div',
                                'attrs' => [
                                    'class' => 'wizard-header',
                                ],
                                'children' => [
                                    [
                                        '$el' => 'h2',
                                        'attrs' => [
                                            'class' => 'wizard-title',
                                        ],
                                        'children' => $step->label,
                                    ],
                                    ...(filled($step->description) ? [[
                                        '$el' => 'p',
                                        'attrs' => [
                                            'class' => 'wizard-description',
                                        ],
                                        'children' => $step->description,
                                    ]] : []),
                                ],
                            ],
                            [
                                '$formkit' => 'group',
                                'id' => $step->label,
                                'name' => $step->label,
                                'children' => $this->content($blocks, $step->content['content'] ?? [], $step, $step->fields->keyBy('id')),
                            ],
                        ],
                    ]),
                    [
                        '$el' => 'nav',
                        'attrs' => [
                            'class' => 'step-nav',
                            'aria-label' => 'Form steps',
                        ],
                        'children' => [
                            [
                                '$el' => 'div',
                                'attrs' => [
                                    'class' => 'step-nav__back',
                                ],
                                'children' => [
                                    [
                                        '$formkit' => 'button',
                                        'disabled' => '$currentStep === 1',
                                        'onClick' => '$setStep(-1)',
                                        'children' => 'Back',
                                    ],
                                ],
                            ],
                            [
                                '$el' => 'div',
                                'attrs' => [
                                    'class' => 'step-progress',
                                    'aria-live' => 'polite',
                                ],
                                'children' => [
                                    [
                                        '$el' => 'p',
                                        'attrs' => [
                                            'class' => 'step-progress__label',
                                        ],
                                        'children' => '$: "Step " + $currentStep + " of " + $totalSteps',
                                    ],
                                    [
                                        '$el' => 'p',
                                        'attrs' => [
                                            'class' => 'step-progress__percent',
                                        ],
                                        'children' => '$percentComplete + "% complete"',
                                    ],
                                ],
                            ],
                            [
                                '$el' => 'div',
                                'attrs' => [
                                    'class' => 'step-nav__next',
                                ],
                                'children' => [
                                    [
                                        '$el' => 'div',
                                        'attrs' => [
                                            'class' => 'step-nav__next-btn',
                                            'style' => [
                                                'if' => '$currentStep === $totalSteps',
                                                'then' => 'display: none;',
                                            ],
                                        ],
                                        'children' => [
                                            [
                                                '$formkit' => 'button',
                                                'onClick' => '$setStep(1)',
                                                'children' => 'Next',
                                            ],
                                        ],
                                    ],
                                    [
                                        '$el' => 'div',
                                        'attrs' => [
                                            'style' => [
                                                'if' => '$currentStep !== $totalSteps',
                                                'then' => 'display: none;',
                                            ],
                                        ],
                                        'children' => [
                                            [
                                                '$formkit' => 'submit',
                                                'label' => 'Submit',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    protected function generateContent(Submissible $submissible): array
    {
        $blocks = app(ResolveBlockRegistry::class)($submissible);

        if ($submissible->is_wizard) {
            $submissible->loadMissing([
                'steps' => [
                    'fields',
                ],
            ]);

            $content = $this->wizardContent($blocks, $submissible);
        } else {
            $submissible->loadMissing([
                'fields',
            ]);

            $content = [
                ...$this->content($blocks, $submissible->content['content'] ?? [], $submissible, $submissible->fields->keyBy('id')),
                [
                    '$formkit' => 'submit',
                    'label' => 'Submit',
                    'disabled' => '$get(form).state.valid !== true',
                ],
            ];
        }

        return $content;
    }

    /**
     * @param array<string, mixed> $component
     *
     * @return array<string, mixed>
     */
    protected function getImageSrc(array $component, Submissible|SubmissibleStep $submissible): array
    {
        $attrs = $component['attrs'] ?? [];
        $src = $attrs['src'] ?? null;
        $uuid = $attrs['id'] ?? null;
        assert(method_exists($submissible, 'media'));
        $media = $submissible->media()->where('uuid', $uuid)->first();

        if ($media instanceof Media) {
            $src = $media->getTemporaryUrl(now()->addMinutes(5));
        }

        return [
            '$el' => 'img',
            'attrs' => [
                ...$attrs,
                'src' => "{$src}",
            ],
        ];
    }
}
