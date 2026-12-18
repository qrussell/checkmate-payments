"""Browser tests for CheckMate Payments, on CheckMate's own test site.

They reuse CheckMate's browser test harness (its tests/e2e/conftest.py and
setup-site.sh), found at $CHKM_CORE_DIR (default: ../checkmate-checkin next
to this repository). See README.md.
"""
import importlib.util
import os

HERE = os.path.dirname(os.path.abspath(__file__))
CORE = os.environ.get('CHKM_CORE_DIR', os.path.join(HERE, '..', '..', '..', 'checkmate-checkin'))
_spec = importlib.util.spec_from_file_location('chkm_core_conftest', os.path.join(CORE, 'tests', 'e2e', 'conftest.py'))
core = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(core)

fx = core.fx
base_url = core.base_url
browser = core.browser
visitor = core.visitor
pytest_runtest_makereport = core.pytest_runtest_makereport
sql = core.sql
mail_log = core.mail_log
E2E_DIR = core.E2E_DIR
SITE = core.SITE
