# Local storage and request boundaries

Use the same PDO connection for administrative state, challenge consumption, results and model promotion. One transaction can reject a replay or roll back an incomplete submission. A model body, checksum and validation flag live together. Promotion changes a database pointer atomically. This avoids separate file locks and filesystem/database synchronization.

Use a session digest for database lookups and store the nonce independently. Keep the controller outside public assets. Separate analysis from response handling so callers can retain application-specific routes and output. Use compact JSON for versioned detector evidence and model tensors. Index searchable fields separately. The trade-off is that deep evidence queries require decoding JSON.

Start with SQLite for small installations and enable InnoDB through PDO for higher concurrency. Group related detectors in Rules and expose replaceable slots through the public Detector interface. This reduces class count while keeping configuration and scoring independent.
