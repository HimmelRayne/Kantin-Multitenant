from kantin_desktop.config import DEFAULT_API_URL, AppConfig, load_config


def test_default_when_no_file(tmp_path):
    config = load_config(tmp_path / "tidak-ada.ini", environ={})
    assert config.api_url == DEFAULT_API_URL
    assert config.timeout == 10.0


def test_reads_ini_and_env_overrides(tmp_path):
    ini = tmp_path / "config.ini"
    ini.write_text("[server]\napi_url = http://192.168.1.10:8000/api/v1/\ntimeout = 5\n", encoding="utf-8")
    assert load_config(ini, environ={}).api_url == "http://192.168.1.10:8000/api/v1"
    assert load_config(ini, environ={}).timeout == 5.0
    assert load_config(ini, environ={"KANTIN_API_URL": "http://x:8000/api/v1"}).api_url == "http://x:8000/api/v1"


def test_invalid_timeout_falls_back(tmp_path):
    ini = tmp_path / "config.ini"
    ini.write_text("[server]\ntimeout = cepat\n", encoding="utf-8")
    assert load_config(ini, environ={}).timeout == 10.0


def test_broadcasting_auth_url():
    assert AppConfig("http://localhost:8000/api/v1").broadcasting_auth_url == "http://localhost:8000/api/broadcasting/auth"


def test_normalize_api_url():
    from kantin_desktop.config import normalize_api_url

    assert normalize_api_url(" http://192.168.1.10:8000/api/v1/ ") == "http://192.168.1.10:8000/api/v1"
    assert normalize_api_url("192.168.1.10:8000") == "http://192.168.1.10:8000/api/v1"
    assert normalize_api_url("https://kantin.example.ac.id") == "https://kantin.example.ac.id/api/v1"
    assert normalize_api_url("https://kantin.example.ac.id/api/v1") == "https://kantin.example.ac.id/api/v1"
    for bad in ("", "ftp://x", "http://"):
        try:
            normalize_api_url(bad)
        except ValueError:
            continue
        raise AssertionError(bad)


def test_save_user_config_roundtrip(tmp_path):
    from kantin_desktop.config import save_user_config, user_config_path

    assert user_config_path({"APPDATA": str(tmp_path)}) == tmp_path / "KantinAdmin" / "config.ini"
    target = save_user_config(AppConfig("http://10.0.0.5:8000/api/v1", 7), tmp_path / "x" / "config.ini")
    loaded = load_config(target, environ={})
    assert loaded.api_url == "http://10.0.0.5:8000/api/v1" and loaded.timeout == 7.0
