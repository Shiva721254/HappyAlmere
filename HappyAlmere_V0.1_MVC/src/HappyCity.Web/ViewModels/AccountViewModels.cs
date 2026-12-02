using HappyCity.Domain;

namespace HappyCity.Web.ViewModels;

public sealed class RegisterFormModel
{
    public string Email { get; set; } = string.Empty;
    public string Passphrase { get; set; } = string.Empty;
    public string ConfirmPassphrase { get; set; } = string.Empty;
    public string? ReturnUrl { get; set; }
    public string? ErrorMessage { get; set; }
}

public sealed class LoginFormModel
{
    public string Email { get; set; } = string.Empty;
    public string Passphrase { get; set; } = string.Empty;
    public string? ReturnUrl { get; set; }
    public string? ErrorMessage { get; set; }
}

public sealed class AccountDashboardViewModel
{
    public string Email { get; init; } = string.Empty;
    public bool IsAdmin { get; init; }
    public IReadOnlyList<DiscoveryItem> Favorites { get; init; } = Array.Empty<DiscoveryItem>();
    public string? StatusMessage { get; init; }
    public string? ErrorMessage { get; init; }
}
