<?php
declare(strict_types=1);

// Trigger for ReferencingObjectsInspectorRuleAssignRef
// Detects assignment by reference to a new object: $var =& new Class()

class SomeClass {
    public string $name;
}

// Should trigger: "Objects are always passed by reference; please correct '= & new '"
$obj =& new SomeClass();

// Should NOT trigger: normal assignment
$obj2 = new SomeClass();
