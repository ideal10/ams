Perfect — switching the relationship between `PropertyTaxAssessment` and tax documents (like invoices and account statements) to a **polymorphic many-to-many** is a solid design for your use case.

---

### ✅ Updated Relationship Design Summary

#### 🔁 Polymorphic Many-to-Many

Each `PropertyTaxAssessment` can belong to multiple `TaxDocuments`, and each `TaxDocument` (invoice, account statement, etc.) can contain multiple `PropertyTaxAssessments`.

---

### 🧱 Pivot Table Structure

You will need a pivot table like:

```bash
assessment_tax_document
```

With columns:

```sql
- id
- property_tax_assessment_id (FK)
- tax_document_id (morph id)
- tax_document_type (morph type: Invoice, Statement, etc.)
- created_at
- updated_at
```

---

### 🧩 Laravel Relationships

#### In `PropertyTaxAssessment.php`:

```php
public function taxDocuments()
{
    return $this->morphToMany(
        TaxDocument::class,
        'tax_document',
        'assessment_tax_document',
        'property_tax_assessment_id',
        'tax_document_id'
    )->withTimestamps();
}
```

#### In each tax document model (e.g. `PropertyTaxInvoice`, `PropertyTaxStatement`):

```php
public function assessments()
{
    return $this->morphedByMany(
        PropertyTaxAssessment::class,
        'tax_document',
        'assessment_tax_document',
        'tax_document_id',
        'property_tax_assessment_id'
    )->withTimestamps();
}
```

> You can also extract a `TaxDocument` interface or abstract class if you want to generalize shared logic across invoices/statements.

---

### 🧾 Use Case Examples

* One **assessment** can be included in:

  * a **partial invoice** in January,
  * a **full invoice** in March,
  * a **statement** in July.

* One **statement** (e.g., for a user portal) can aggregate multiple **assessments** from different years.

---

Let me know if you want help:

* Writing the migration,
* Creating test factories/seeds for this relationship,
* Or generating a Laravel Livewire/Inertia component to manage document-to-assessment selection.
