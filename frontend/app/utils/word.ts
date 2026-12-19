/** Version Word d'un document proposé en PDF : même adresse, « .docx » à la place de « .pdf » */
export function versionWord(url: string): string {
  return url.replace(/\.pdf(?=\?|$)/, '.docx')
}
