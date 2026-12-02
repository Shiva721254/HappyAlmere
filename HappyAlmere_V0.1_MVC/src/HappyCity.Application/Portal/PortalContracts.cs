using HappyCity.Domain;

namespace HappyCity.Application.Portal;

public interface IPortalFeature
{
    bool IsEnabled { get; }
    bool AllowHttpLoopbackCookie { get; }
}

public interface IFavoriteRepository
{
    Task<IReadOnlyList<string>> GetSlugsForUserAsync(Guid userId, string citySlug, CancellationToken cancellationToken = default);
    Task<bool> IsFavoriteAsync(Guid userId, string citySlug, string entrySlug, CancellationToken cancellationToken = default);
    Task<bool> ToggleAsync(Guid userId, string citySlug, string entrySlug, CancellationToken cancellationToken = default);
    Task DeleteAllForUserAsync(Guid userId, CancellationToken cancellationToken = default);
}

public interface IPortalAuditRepository
{
    Task RecordAsync(Guid? actorUserId, string action, string targetType, string targetId, string summary, CancellationToken cancellationToken = default);
    Task<IReadOnlyList<PortalAuditEvent>> GetRecentAsync(int limit = 50, CancellationToken cancellationToken = default);
}

public static class AccountValidation
{
    public const int MinimumPassphraseLength = 12;
    public const int MaximumPassphraseLength = 128;
    public const int MaximumEmailLength = 254;

    public static string? ValidateEmail(string? email)
    {
        if (string.IsNullOrWhiteSpace(email))
            return "Vul een geldig e-mailadres in.";

        var trimmed = email.Trim();
        if (trimmed.Length > MaximumEmailLength || ContainsUnsafeChars(trimmed))
            return "Vul een geldig e-mailadres in.";

        var at = trimmed.IndexOf('@');
        if (at <= 0 || at != trimmed.LastIndexOf('@') || at >= trimmed.Length - 3)
            return "Vul een geldig e-mailadres in.";

        var domain = trimmed[(at + 1)..];
        if (!domain.Contains('.') || domain.StartsWith('.') || domain.EndsWith('.') || domain.Contains(' '))
            return "Vul een geldig e-mailadres in.";

        return null;
    }

    public static string? ValidatePassphrase(string? value)
    {
        if (string.IsNullOrEmpty(value) || value.Length < MinimumPassphraseLength || value.Length > MaximumPassphraseLength)
            return $"Kies een wachtwoord van minimaal {MinimumPassphraseLength} tekens.";

        if (value.Contains('\0'))
            return "Wachtwoord bevat ongeldige tekens.";

        var hasUpper = false;
        var hasLower = false;
        var hasDigit = false;
        foreach (var c in value)
        {
            if (char.IsUpper(c)) hasUpper = true;
            else if (char.IsLower(c)) hasLower = true;
            else if (char.IsDigit(c)) hasDigit = true;
        }

        if (!hasUpper || !hasLower || !hasDigit)
            return "Gebruik minimaal één hoofdletter, één kleine letter en één cijfer.";

        return null;
    }

    public static bool ContainsUnsafeChars(string value)
    {
        foreach (var c in value)
        {
            if (c == '\0' || (char.IsControl(c) && c != '\n' && c != '\r' && c != '\t'))
                return true;
        }

        return false;
    }
}
