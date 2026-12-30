<?php

namespace Doppar\Desk\Related;

use Doppar\Desk\Form\Fields\RelationField;
use Phaseolies\Database\Entity\Builder;

class AttachField extends RelationField
{
    protected ?RelatedResource $source = null;

    /**
     * Set the relation that the picked rows are added to
     *
     * @param RelatedResource $source
     * @return static
     */
    public function from(RelatedResource $source): static
    {
        $this->source = $source;

        return $this;
    }

    /**
     * Determine if several rows can be picked
     *
     * @return bool
     */
    public function isMany(): bool
    {
        return !$this->source()->isSingle();
    }

    /**
     * Get the rows to pick from, before the scope of the field
     *
     * @return Builder
     */
    protected function candidates(): Builder
    {
        return $this->source()->candidates();
    }

    /**
     * Get how the rows are found
     *
     * @return array{related: \Phaseolies\Database\Entity\Model, key: string, column: string|null}
     */
    protected function link(): array
    {
        $related = $this->source()->newEntity();

        return ['related' => $related, 'key' => $related->getKeyName(), 'column' => null];
    }

    /**
     * Get the relation that the picked rows are added to
     *
     * @return RelatedResource
     */
    private function source(): RelatedResource
    {
        return $this->source ?? throw new \LogicException("The field \"{$this->name}\" does not know its relation yet.");
    }
}
