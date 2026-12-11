# Contribuer au projet (qualité & workflow)

Ce document décrit les toolings de qualité utilisés sur le projet et le workflow recommandé pour s’assurer que le code est propre (lint/format, static analysis, tests) avant de créer une PR ou de committer.

## Toolings de qualité (d’après `composer.json`)

### PHP syntax / vérification basique
- `gn:lint:php` (lint PHP) : `parallel-lint ...`

### Format & style PHP
- `gn:style:check` : `php-cs-fixer check -v`
- `gn:style:diff` : `php-cs-fixer check --diff` (montre ce qui changerait)
- `gn:style:fix` : `php-cs-fixer fix` (applique les corrections)

### Règles de style supplémentaires (PHPCS / PHPCBF)
- `gn:cs` : `phpcs`
- `gn:cs:diff` : `phpcs --report=diff` (montre ce qui changerait)
- `gn:cs:fix` : `phpcbf` (applique les corrections)

### Twig
- `gn:lint:twig` : `twig-cs-fixer lint -- templates`
- `gn:twig:fix` : `twig-cs-fixer fix -- templates`

### Analyse statique
- `gn:stan` : `phpstan analyse` (vérification niveau code + types via la config)

### Tests
- `gn:test` : `pest` (suite de tests)

### Type coverage
- `gn:type-coverage` : `pest --type-coverage` (valide le niveau de typage attendu via le plugin Pest)

### Rector (refactorings automatiques)
- `gn:rector:try` : `rector --dry-run` (analyse uniquement, sans modifier)
- `gn:rector:fix` : `rector` (applique les refactorings)

### Raccourci “tout-en-un” lint
- `gn:lint` : enchaîne `gn:lint:php`, `gn:style:check`, `gn:lint:twig`

## Workflow recommandé avant commit / PR

1. Une fois le développement terminé (et avant de commit), lance :
   - `lando composer gn:lint`

2. Si `gn:lint` échoue (souvent côté formatage) :
   - inspecter le diff de format :
     - `lando composer gn:style:diff`
   - appliquer les corrections format :
     - `lando composer gn:style:fix`
   - si des templates Twig posent encore problème :
     - `lando composer gn:twig:fix`

3. Refaire une passe de contrôle complète :
   - `lando composer gn:lint`

4. Rector (optionnel mais recommandé avant soumission si vous avez touché au code)
   - analyse “dry-run” :
     - `lando composer gn:rector:try`
   - si tout est pertinent, application :
     - `lando composer gn:rector:fix`
   - puis, s’assurer que le code est toujours formaté :
     - `lando composer gn:lint`

5. Contrôles “qualité renforcée” (si nécessaire selon la taille/risque du changement)
   - types (type coverage) :
     - `lando composer gn:type-coverage`
   - analyse statique :
     - `lando composer gn:stan`
   - tests :
     - `lando composer gn:test`

## Notes pratiques

- Les commandes d’analyse et de correction doivent être exécutées via `lando` :
  - toutes les commandes ci-dessus passent par `lando composer ...`
- `gn:lint` ne lance pas `phpstan` ni `pest` : utilisez-les en étape optionnelle (section “qualité renforcée”).

## Convention de nommage DTO

- Les DTO doivent être placés dans `src/Dto` (et non dans `src/Entity`).
- Par défaut, ne pas suffixer les classes DTO avec `Dto`.
- Exception : si un autre type existe déjà avec le même nom de classe court dans `Gaapse\*` (Entity, Value Object, Service, etc.), alors suffixer la classe DTO avec `Dto` pour éviter l’ambiguïté.
- Exemples :
  - `src/Dto/LdapWriteResult.php` (pas de collision)
  - `src/Dto/UserDto.php` (si `Gaapse\Entity\User` existe déjà)

