<?php
declare(strict_types=1);

// Trigger for ReferencingObjectsInspectorRuleFunction
// Detects function parameters that pass objects by reference unnecessarily

class MyObject {
    public string $name;
}

// Should trigger: object type-hint passed by reference without default and without reassignment
function processObjectByRef(MyObject &$param): void {
    echo $param->name;
}

// Should trigger: nullable object type-hint passed by reference without default
function processNullableObjectByRef(?MyObject &$param): void {
    if ($param !== null) {
        echo $param->name;
    }
}

// Should NOT trigger: scalar type passed by reference
function processScalarByRef(string &$param): void {
    $param = 'modified';
}

// Should NOT trigger: has a default value
function processObjectWithDefault(MyObject &$param = null): void {
    echo $param->name;
}

// Should NOT trigger: parameter is reassigned inside the function
function processObjectReassigned(MyObject &$param): void {
    $param = new MyObject();
}

// Should NOT trigger: parameter used in boolean context
function processObjectInBooleanContext(MyObject &$param): void {
    if ($param) {
        echo 'exists';
    }
}

// Should NOT trigger: mixed type
function processMixedByRef(mixed &$param): void {
    echo $param;
}

// Should NOT trigger: array type
function processArrayByRef(array &$param): void {
    $param[] = 'item';
}
