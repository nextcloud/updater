# SPDX-FileCopyrightText: 2016 Nextcloud GmbH and Nextcloud contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
Feature: CLI updater

  Scenario: No update is available - 26.0.0
    Given the current version is 26.0.0
    When the CLI updater is run
    Then the output should contain "Could not find config.php"

  Scenario: No update is available - 26.0.0
    Given the current installed version is 26.0.0
    And there is no update available
    When the CLI updater is run successfully
    Then the installed version should be 26.0.0
    And maintenance mode should be off
    And upgrade is not required

  Scenario: Update is available - 26.0.0 to 26.0.13
    Given the current installed version is 26.0.0
    And there is an update to version 26.0.13 available
    When the CLI updater is run successfully
    Then the installed version should be 26.0.1
    And maintenance mode should be off
    And upgrade is not required

  Scenario: Invalid update is available - 26.0.0 to 26.0.503
    Given the current installed version is 26.0.0
    And there is an update to version 26.0.503 available
    When the CLI updater is run
    Then the return code should not be 0
    And the output should contain "All downloads failed."
    And the installed version should be 26.0.0
    And maintenance mode should be off
    And upgrade is not required

  Scenario: Update without valid signature is being offered - 26.0.0 to 26.0.3
    Given the current installed version is 26.0.0
    # This works because 26.0.3 is in the signature list with an invalid signature
    And there is an update to version 26.0.3 available
    When the CLI updater is run
    Then the return code should not be 0
    And the output should contain "Signature of update is not valid"
    And the installed version should be 26.0.0
    And maintenance mode should be off
    And upgrade is not required

  Scenario: Update to older version - 26.0.0 to 25.0.1
    Given the current installed version is 26.0.0
    And there is an update to version 25.0.1 available
    When the CLI updater is run
    Then the return code should not be 0
    And the output should contain "Downloaded version is lower than installed version"
    And the installed version should be 26.0.0
    And maintenance mode should be off
    And upgrade is not required

  Scenario: Update is available but autoupdate is disabled - 26.0.0 to 26.0.1
    Given the current installed version is 26.0.0
    And the autoupdater is disabled
    And there is an update to version 26.0.1 available
    When the CLI updater is run
    Then the installed version should be 26.0.0
    And maintenance mode should be off
    And upgrade is not required

  Scenario: Update is available and apps2 folder is there and configured - 26.0.0 to 26.0.13
    Given the current installed version is 26.0.0
    And there is an update to version 26.0.13 available
    And there is a folder called "apps2"
    And there is a config for a secondary apps directory called "apps2"
    When the CLI updater is run successfully
    Then the installed version should be 26.0.1
    And maintenance mode should be off
    And upgrade is not required

  Scenario: Update is available and apps2 folder is there and not configured - 26.0.0 to 26.0.13
    Given the current installed version is 26.0.0
    And there is an update to version 26.0.13 available
    And there is a folder called "apps2"
    When the CLI updater is run
    Then the return code should not be 0
    And the output should contain "The following extra files have been found"
    And the output should contain the installation path "apps2"
    And the installed version should be 26.0.0
    And maintenance mode should be off
    And upgrade is not required

  Scenario: Non-writable files are reported with full paths
    Given the current installed version is 26.0.0
    And there is an update to version 26.0.13 available
    And the file "core/path-test/duplicate" is not writable
    And the file "themes/example/path-test/duplicate" is not writable
    And the file "themes/README" is not writable
    When the CLI updater is run
    Then the return code should not be 0
    And the output should contain "The following places can not be written to"
    And the output should contain the installation path "core/path-test/duplicate"
    And the output should contain the installation path "themes/example/path-test/duplicate"
    And the output should contain the installation path "themes/README"
    And the installed version should be 26.0.0
    And maintenance mode should be off
    And upgrade is not required

  Scenario: Update server returns HTTP 500 - 26.0.0
    Given the current installed version is 26.0.0
    And the update server returns HTTP status 500
    When the CLI updater is run
    Then the return code should not be 0
    And the output should contain "Update server returned unexpected HTTP status 500"
    And the installed version should be 26.0.0
    And maintenance mode should be off
    And upgrade is not required

  Scenario: Update server returns invalid XML - 26.0.0
    Given the current installed version is 26.0.0
    And the update server returns invalid XML
    When the CLI updater is run
    Then the return code should not be 0
    And the output should contain "Could not parse updater server XML response"
    And the installed version should be 26.0.0
    And maintenance mode should be off
    And upgrade is not required

  Scenario Outline: Reject non-XML content types
    Given the current installed version is 26.0.0
    And the update server returns 200 with content type "<type>" and body "<body>"
    When the CLI updater is run
    Then the return code should not be 0
    And the output should contain "Update server returned unexpected Content-Type"
    And the installed version should be 26.0.0
    And maintenance mode should be off
    And upgrade is not required

    Examples:
      | type             | body         |
      | text/html        | <nextcloud/> |
      | application/json | <nextcloud/> |
      | missing          | <nextcloud/> |

  Scenario Outline: Accept XML and empty update responses
    Given the current installed version is 26.0.0
    And the update server returns <status> with content type "<type>" and body "<body>"
    When the CLI updater is run successfully
    Then the output should contain "No update available"
    And the installed version should be 26.0.0
    And maintenance mode should be off
    And upgrade is not required

    Examples:
      | status | type                           | body         |
      | 200    | application/xml; charset=UTF-8 | <nextcloud/> |
      | 200    | TEXT/XML                       | <nextcloud/> |
      | 200    | text/html                      | empty        |
      | 204    | missing                        | empty        |

  Scenario: Update server is unreachable - 26.0.0
    Given the current installed version is 26.0.0
    And the update server is unreachable
    When the CLI updater is run
    Then the return code should not be 0
    And the output should contain "Could not do request to updater server"
    And the installed version should be 26.0.0
    And maintenance mode should be off
    And upgrade is not required

  Scenario: Update via local file URL with --no-verify - 26.0.0 to 26.0.13
    Given the current installed version is 26.0.0
    And the archive for version 26.0.13 is available locally
    When the CLI updater is run with local file URL for version 26.0.13 and --no-verify successfully
    Then the installed version should be 26.0.1
    And maintenance mode should be off
    And upgrade is not required

  Scenario: Update via local file URL without --no-verify fails - 26.0.0 to 26.0.13
    Given the current installed version is 26.0.0
    And the archive for version 26.0.13 is available locally
    When the CLI updater is run with local file URL for version 26.0.13
    Then the return code should not be 0
    And the output should contain "You need to provide a signature with --signature or skip integrity check with --no-verify."
    And the installed version should be 26.0.0
    And maintenance mode should be off
    And upgrade is not required
