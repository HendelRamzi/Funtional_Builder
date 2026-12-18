using System.Net;
using System.Text.Json;
using Microsoft.Web.WebView2.Core;
using Microsoft.Web.WebView2.WinForms;

internal static class Program
{
    [STAThread]
    private static void Main()
    {
        ApplicationConfiguration.Initialize();
        try
        {
            var config = Path.Combine(AppContext.BaseDirectory, "desktop.json");
            using var settings = JsonDocument.Parse(File.ReadAllText(config));
            var port = settings.RootElement.GetProperty("port").GetInt32();
            if (port is < 1024 or > 65535)
                throw new InvalidDataException("Le port local configuré est invalide.");

            Application.Run(new DesktopWindow(new Uri($"http://127.0.0.1:{port}/")));
        }
        catch (Exception ex) when (ex is IOException or JsonException or InvalidOperationException or ArgumentException)
        {
            MessageBox.Show("Functional Builder n’a pas pu lire sa configuration. Relancez le programme d’installation.",
                "Functional Builder", MessageBoxButtons.OK, MessageBoxIcon.Error);
        }
    }
}

internal sealed class DesktopWindow : Form
{
    private readonly Uri _origin;
    private readonly WebView2 _view = new() { Dock = DockStyle.Fill };
    private readonly CancellationTokenSource _closing = new();

    public DesktopWindow(Uri origin)
    {
        _origin = origin;
        Text = "Functional Builder";
        Icon = System.Drawing.Icon.ExtractAssociatedIcon(Application.ExecutablePath);
        Width = 1360;
        Height = 880;
        MinimumSize = new Size(800, 600);
        Controls.Add(_view);
        Shown += async (_, _) => await LoadApplication();
        FormClosed += (_, _) => _closing.Cancel();
    }

    private bool IsLocal(string url) =>
        Uri.TryCreate(url, UriKind.Absolute, out var address) &&
        address.Scheme == _origin.Scheme && address.Host == _origin.Host &&
        address.Port == _origin.Port && address.UserInfo.Length == 0;

    private async Task LoadApplication()
    {
        try
        {
            using var handler = new HttpClientHandler { UseProxy = false, AllowAutoRedirect = false };
            using var client = new HttpClient(handler) { Timeout = TimeSpan.FromSeconds(2) };
            for (var attempt = 0; ; attempt++)
            {
                try
                {
                    using var response = await client.GetAsync(new Uri(_origin, "/up"), _closing.Token);
                    if (response.StatusCode == HttpStatusCode.OK)
                        break;
                }
                catch (HttpRequestException) when (attempt < 14) { }
                catch (TaskCanceledException) when (!_closing.IsCancellationRequested && attempt < 14) { }

                if (attempt >= 14)
                    throw new HttpRequestException("Le service local ne répond pas.");

                await Task.Delay(750, _closing.Token);
            }

            var profile = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
                "Functional Builder", "WebView2");
            var options = new CoreWebView2EnvironmentOptions("--no-proxy-server");
            var environment = await CoreWebView2Environment.CreateAsync(userDataFolder: profile, options: options);
            if (_closing.IsCancellationRequested)
                return;

            await _view.EnsureCoreWebView2Async(environment);
            var browser = _view.CoreWebView2;
            browser.Settings.AreDevToolsEnabled = false;
            browser.Settings.AreHostObjectsAllowed = false;
            browser.Settings.IsWebMessageEnabled = false;
            browser.Settings.IsPasswordAutosaveEnabled = false;
            browser.Settings.IsGeneralAutofillEnabled = false;
            browser.NavigationStarting += (_, args) => args.Cancel = !IsLocal(args.Uri);
            browser.FrameNavigationStarting += (_, args) => args.Cancel = !IsLocal(args.Uri);
            browser.AddWebResourceRequestedFilter("*", CoreWebView2WebResourceContext.All,
                CoreWebView2WebResourceRequestSourceKinds.All);
            browser.WebResourceRequested += (_, args) =>
            {
                if (!IsLocal(args.Request.Uri) &&
                    !args.Request.Uri.StartsWith("data:", StringComparison.OrdinalIgnoreCase) &&
                    !args.Request.Uri.StartsWith("blob:" + _origin.AbsoluteUri, StringComparison.OrdinalIgnoreCase))
                    args.Response = environment.CreateWebResourceResponse(null, 403, "Local application only", "");
            };
            browser.NewWindowRequested += (_, args) =>
            {
                args.Handled = true;
                if (IsLocal(args.Uri))
                    browser.Navigate(args.Uri);
            };
            browser.PermissionRequested += (_, args) => args.State = CoreWebView2PermissionState.Deny;
            browser.Navigate(new Uri(_origin, "/admin").AbsoluteUri);
        }
        catch (OperationCanceledException) when (_closing.IsCancellationRequested) { }
        catch (Exception)
        {
            if (_closing.IsCancellationRequested)
                return;

            MessageBox.Show(this, "Impossible d’ouvrir l’application locale. Vérifiez les services Functional Builder et le runtime WebView2.",
                Text, MessageBoxButtons.OK, MessageBoxIcon.Error);
            Close();
        }
    }
}
