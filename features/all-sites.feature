Feature: Run WP-CLI commands across all multisite sites

  Scenario: Rejects --all-sites on non-multisite
    Given a WP install

    When I try `wp option get blogname --all-sites`
    Then STDERR should contain:
      """
      --all-sites requires a WordPress multisite installation.
      """
    And the return code should be 1

  @require-mysql
  Scenario: Rejects --all-sites together with --url
    Given a WP multisite install

    When I try `wp option get blogname --all-sites --url=example.com`
    Then STDERR should contain:
      """
      Cannot use --all-sites together with --url.
      """
    And the return code should be 1

  @require-mysql
  Scenario: Runs command on all sites
    Given a WP multisite install
    And I run `wp site create --slug=second`

    When I run `wp option get blogname --all-sites`
    Then STDOUT should contain:
      """
      --- [1/2]
      """
    And STDOUT should contain:
      """
      --- [2/2]
      """
    And STDOUT should contain:
      """
      Success: Ran on 2 site(s).
      """
    And the return code should be 0

  @require-mysql
  Scenario: Exclude site by blog ID
    Given a WP multisite install
    And I run `wp site create --slug=second`
    And I run `wp site create --slug=third`

    When I run `wp option get blogname --all-sites --except=2`
    Then STDOUT should contain:
      """
      Success: Ran on 2 site(s).
      """

  @require-mysql
  Scenario: Exclude site by URL
    Given a WP multisite install
    And I run `wp site create --slug=second`
    And I run `wp site create --slug=third`

    When I run `wp option get blogname --all-sites --except=example.com/second`
    Then STDOUT should contain:
      """
      Success: Ran on 2 site(s).
      """

  @require-mysql
  Scenario: Excluding all sites errors
    Given a WP multisite install

    When I try `wp option get blogname --all-sites --except=1`
    Then STDERR should contain:
      """
      All sites were excluded by --except. Nothing to run.
      """
    And the return code should be 1

  @require-mysql
  Scenario: Stops on first error by default
    Given a WP multisite install
    And I run `wp site create --slug=second`

    When I try `wp option update --all-sites`
    Then STDERR should contain:
      """
      Command failed on
      """
    And STDERR should contain:
      """
      Use --continue-on-error to skip failures.
      """
    And the return code should be 1

  @require-mysql
  Scenario: Continue on error runs all sites
    Given a WP multisite install
    And I run `wp site create --slug=second`

    When I try `wp option update --all-sites --continue-on-error`
    Then STDOUT should contain:
      """
      --- [1/2]
      """
    And STDOUT should contain:
      """
      --- [2/2]
      """
    And STDOUT should contain:
      """
      0 succeeded, 2 failed
      """
    And the return code should be 1
