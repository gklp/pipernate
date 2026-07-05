<?php

declare(strict_types=1);

namespace Pipernate\Model\Relation;

enum RelationType
{
    /** FK on this model points at the target's key; yields a single model. */
    case ManyToOne;
    /** FK on the target points back at this model's key; yields a list. */
    case OneToMany;
    /** Like OneToMany but yields a single model (or null). */
    case OneToOne;
    /** Many-to-many via a pivot table; yields a list. */
    case ManyToMany;
}
