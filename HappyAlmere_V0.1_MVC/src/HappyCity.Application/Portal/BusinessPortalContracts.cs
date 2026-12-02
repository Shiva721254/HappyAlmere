using System.Text;
using HappyCity.Domain;

namespace HappyCity.Application.Portal;

public interface IBusinessPortalRepository
{
    Task<BusinessSubmission> CreateSubmissionAsync(BusinessSubmission submission, CancellationToken cancellationToken = default);
    Task<IReadOnlyList<BusinessSubmission>> GetSubmissionsForUserAsync(Guid userId, string citySlug, CancellationToken cancellationToken = default);
    Task<IReadOnlyList<BusinessSubmission>> GetPendingSubmissionsAsync(string citySlug, CancellationToken cancellationToken = default);
    Task<BusinessSubmission?> FindSubmissionAsync(Guid id, CancellationToken cancellationToken = default);
    Task<bool> WithdrawSubmissionAsync(Guid id, Guid ownerUserId, CancellationToken cancellationToken = default);
    Task<BusinessSubmission?> ModerateSubmissionAsync(Guid id, string newStatus, Guid moderatorUserId, string? moderatorNote, string? publishedSlug, CancellationToken cancellationToken = default);

    Task<BusinessClaim> CreateClaimAsync(BusinessClaim claim, CancellationToken cancellationToken = default);
    Task<IReadOnlyList<BusinessClaim>> GetClaimsForUserAsync(Guid userId, string citySlug, CancellationToken cancellationToken = default);
    Task<IReadOnlyList<BusinessClaim>> GetPendingClaimsAsync(string citySlug, CancellationToken cancellationToken = default);
    Task<bool> WithdrawClaimAsync(Guid id, Guid ownerUserId, CancellationToken cancellationToken = default);
    Task<BusinessClaim?> ModerateClaimAsync(Guid id, string newStatus, Guid moderatorUserId, string? moderatorNote, CancellationToken cancellationToken = default);
}

public interface ICatalogModerationPublisher
{
    Task<string> PublishApprovedSubmissionAsync(BusinessSubmission submission, CancellationToken cancellationToken = default);
}

public static class PortalSubmissionValidation
{
    private static readonly HashSet<string> AllowedCategories = new(StringComparer.Ordinal)
    {
        DiscoveryCategories.Activities,
        DiscoveryCategories.Food,
        DiscoveryCategories.Savings,
        DiscoveryCategories.Services,
        DiscoveryCategories.Shopping
    };

    public static readonly IReadOnlyList<string> AlmereDistricts =
    [
        "Almere Stad",
        "Almere Haven",
        "Almere Buiten",
        "Almere Poort",
        "Almere Hout",
        "Almere Oosterwold",
        "Almere (stadsbreed)"
    ];

    public static string? ValidateSubmission(string? title, string? category, string? district, string? description, string? officialDomain, string? contactNote)
    {
        if (string.IsNullOrWhiteSpace(title) || title.Trim().Length is < 3 or > 120 || AccountValidation.ContainsUnsafeChars(title))
            return "Vul een duidelijke naam in (3 tot 120 tekens).";

        if (string.IsNullOrWhiteSpace(category) || !AllowedCategories.Contains(category.Trim().ToLowerInvariant()))
            return "Kies een geldige categorie.";

        if (string.IsNullOrWhiteSpace(district) || district.Trim().Length is < 2 or > 60 || AccountValidation.ContainsUnsafeChars(district))
            return "Kies een geldig stadsdeel in Almere.";

        if (string.IsNullOrWhiteSpace(description) || description.Trim().Length is < 20 or > 520 || AccountValidation.ContainsUnsafeChars(description))
            return "Geef een feitelijke beschrijving van 20 tot 520 tekens.";

        if (!string.IsNullOrWhiteSpace(officialDomain))
        {
            var normalizedDomain = NormalizeDomain(officialDomain);
            if (!IsValidPublicDomain(normalizedDomain))
                return "Vul een geldige domeinnaam in zonder http:// of pad (bijvoorbeeld: mijnzaak.nl).";
        }

        if (!string.IsNullOrWhiteSpace(contactNote) && (contactNote.Trim().Length > 300 || AccountValidation.ContainsUnsafeChars(contactNote)))
            return "Opmerking voor redactie mag maximaal 300 tekens zijn.";

        return null;
    }

    public static string? ValidateClaim(string? claimantRole, string? proposedChanges)
    {
        if (string.IsNullOrWhiteSpace(claimantRole) || claimantRole.Trim().Length is < 2 or > 80 || AccountValidation.ContainsUnsafeChars(claimantRole))
            return "Geef je relatie tot de locatie aan (bijvoorbeeld: Eigenaar of Beheerder).";

        if (string.IsNullOrWhiteSpace(proposedChanges) || proposedChanges.Trim().Length is < 10 or > 800 || AccountValidation.ContainsUnsafeChars(proposedChanges))
            return "Beschrijf de gewenste wijziging of claim duidelijk (10 tot 800 tekens).";

        return null;
    }

    public static string NormalizeDomain(string raw)
    {
        var value = raw.Trim().ToLowerInvariant();
        if (value.StartsWith("https://", StringComparison.Ordinal)) value = value[8..];
        else if (value.StartsWith("http://", StringComparison.Ordinal)) value = value[7..];
        if (value.StartsWith("www.", StringComparison.Ordinal)) value = value[4..];
        return value.TrimEnd('/');
    }

    public static bool IsValidPublicDomain(string? domain)
    {
        if (string.IsNullOrEmpty(domain) || domain.Length is < 4 or > 100)
            return false;

        var labels = domain.Split('.');
        if (labels.Length < 2)
            return false;

        foreach (var label in labels)
        {
            if (label.Length is < 1 or > 63)
                return false;
            if (!IsLowerAlphaNum(label[0]) || !IsLowerAlphaNum(label[^1]))
                return false;
            foreach (var c in label)
            {
                if (!IsLowerAlphaNum(c) && c != '-')
                    return false;
            }
        }

        var tld = labels[^1];
        if (tld.Length is < 2 or > 24)
            return false;
        foreach (var c in tld)
        {
            if (c is < 'a' or > 'z')
                return false;
        }

        return true;
    }

    public static string ToSafeSlug(string title)
    {
        var normalized = title.Normalize(NormalizationForm.FormD).ToLowerInvariant();
        var sb = new StringBuilder(Math.Min(normalized.Length, 80));
        var lastDash = true;
        foreach (var c in normalized)
        {
            if (c is >= 'a' and <= 'z' or >= '0' and <= '9')
            {
                sb.Append(c);
                lastDash = false;
            }
            else if ((c == ' ' || c == '-' || c == '_' || c == '/') && !lastDash && sb.Length > 0)
            {
                sb.Append('-');
                lastDash = true;
            }

            if (sb.Length >= 80)
                break;
        }

        var result = sb.ToString().Trim('-');
        return DiscoveryFilter.IsValidSlug(result) ? result : "almere-plek-" + Guid.NewGuid().ToString("N")[..8];
    }

    private static bool IsLowerAlphaNum(char c) =>
        c is (>= 'a' and <= 'z') or (>= '0' and <= '9');
}
