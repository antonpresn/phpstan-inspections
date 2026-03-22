<?php
declare(strict_types=1);

// Trigger for ReferencingObjectsInspectorRuleMethod
// Detects class method parameters that pass objects by reference unnecessarily

class TargetObject {
    public int $value;
}

class Processor {
    // Should trigger: object type-hint passed by reference without default and without reassignment
    public function handleObject(TargetObject &$obj): void {
        echo $obj->value;
    }

    // Should trigger: nullable object type-hint passed by reference without default
    public function handleNullableObject(?TargetObject &$obj): void {
        if ($obj !== null) {
            echo $obj->value;
        }
    }

    // Should NOT trigger: scalar type passed by reference
    public function handleScalar(int &$value): void {
        $value++;
    }

    // Should NOT trigger: has a default value
    public function handleObjectWithDefault(TargetObject &$obj = null): void {
        echo $obj->value;
    }

    // Should NOT trigger: parameter is reassigned inside the method
    public function handleObjectReassigned(TargetObject &$obj): void {
        $obj = new TargetObject();
    }

    // Should NOT trigger: parameter used in boolean context
    public function handleObjectInBooleanContext(TargetObject &$obj): void {
        if ($obj) {
            echo 'exists';
        }
    }
}
