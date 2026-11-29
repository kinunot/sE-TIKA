// Draft for a research prototype. Review with the institution's adviser/ethics board and a legal or data protection reviewer before real participants use it. Fill all bracketed placeholders.

export const PRIVACY_NOTICE_VERSION = '2026-11-29'
export const PRIVACY_LAST_UPDATED = '29 November 2026'
export const PRIVACY_CONTACT_EMAIL = 'etikateam1@gmail.com'

export const PRIVACY_NOTICE = [
  {
    heading: 'About this notice',
    paragraphs: [
      'E-TIKA Police is a research prototype for ethics and professional-standards training and is not an official PNP system. This notice explains how your personal data is processed under the Data Privacy Act of 2012 (Republic Act No. 10173), its Implementing Rules and Regulations, and issuances of the National Privacy Commission (NPC). Personal information controller: E-TIKA Team, Philippines. Contact: E-TIKA Team (Privacy Contact), etikateam1@gmail.com.',
    ],
  },
  {
    heading: 'What we collect',
    bullets: [
      'Your name and email address.',
      'Your password, stored only as a one-way hash.',
      'Your scenario attempts and the options you chose.',
      'Reflections you write.',
      'Knowledge-check answers and scores.',
      'Certificates and milestones earned.',
      'Feedback you send.',
      'One-time email verification codes, which are short-lived and stored hashed.',
      'Basic security and technical records such as sign-in times and request logs.',
      'A minimal account-deletion audit record containing the account ID and deletion time.',
    ],
  },
  {
    heading: 'What we ask you NOT to enter',
    paragraphs: [
      'Do not enter real names of other people, real incident details, confidential or official records, or any personal data of others. Reflections should describe your own reasoning only. This limits the sensitive personal information the system receives.',
    ],
  },
  {
    heading: 'Why we process it (purpose)',
    paragraphs: [
      'We process your data to provide the training, track your progress, issue certificates, send account and verification emails, keep the service secure, and (in aggregated or anonymised form) evaluate the prototype for research. We do not sell your data, use it for advertising, or use it for personnel evaluation or any decision about your employment.',
    ],
  },
  {
    heading: 'Legal basis',
    paragraphs: [
      'We rely on your consent, given when you create your account, under the Act’s criteria for lawful processing. We also process data as needed for security and to keep records of that consent. You can withdraw consent at any time (see Your rights).',
    ],
  },
  {
    heading: 'Data privacy principles we follow',
    bullets: [
      'Transparency: we tell you what we collect and why.',
      'Legitimate purpose: we use data only for the purposes stated above, which are not contrary to law, morals or public policy.',
      'Proportionality: we collect only what is needed for those purposes.',
    ],
  },
  {
    heading: 'Who can see your data',
    paragraphs: [
      'Only you can see your attempts, reflections and knowledge results. Administrators can see aggregate counts only, not individual reflections. Service providers that help run the system (email delivery: Google (Gmail); hosting: Servers managed by the E-TIKA Team") process data only to provide their service. We do not share your personal data with other parties unless the law requires it.',
    ],
  },
  {
    heading: 'Where and how long',
    paragraphs: [
      'Your data is stored on the Philippines. It is kept for until the end of the research study plus 6 months, unless you delete your account sooner, then deleted or anonymised. Minimal account-deletion audit records are retained for 	15 working days. Unverified registrations and verification codes expire within minutes and are deleted.',
    ],
  },
  {
    heading: 'How we protect it',
    paragraphs: [
      'Passwords are hashed; verification codes are hashed and expire; sign-in is protected against repeated attempts; access is limited by account role; correct answers are not sent to your browser before you answer; HTTPS is used when deployed; backups are made with limited access and deleted after 30 days. No system is perfectly secure.',
    ],
  },
  {
    heading: 'Your rights under the Data Privacy Act',
    bullets: [
      'Right to be informed: you can learn how your personal data is collected and used from this notice.',
      'Right to access: you can download your data in Settings.',
      'Right to object: you can object to processing, including processing based on consent, in Settings by deleting your account or by contacting us.',
      'Right to rectification or correction: edit your name in Settings or contact us to correct inaccurate data.',
      'Right to erasure or blocking: delete your account in Settings or contact us to request erasure or blocking.',
      'Right to data portability: download a structured, machine-readable copy of your data in Settings.',
      'Right to damages: you may seek damages if you suffer injury from inaccurate, incomplete, outdated or false data, data unlawfully obtained, or unauthorised use of your data.',
      'Right to file a complaint: you may file a complaint with the National Privacy Commission.',
    ],
    paragraphs: [
      'These rights may be exercised by your lawful representatives and are subject to the limitations in the Act. We respond to requests sent to etikateam1@gmail.com within 15 working days.',
    ],
  },
  {
    heading: 'Personal data breaches',
    paragraphs: [
      'If a breach occurs that requires notification, we will notify the NPC and the affected users within 72 hours of knowing about it or reasonably believing it occurred, and tell you what happened and what we are doing about it.',
    ],
  },
  {
    heading: 'Complaints',
    paragraphs: [
      'You may contact etikateam1@gmail.com first. You may also contact the National Privacy Commission: website https://www.privacy.gov.ph, email info@privacy.gov.ph, complaints are filed through complaints@privacy.gov.ph.',
    ],
  },
  {
    heading: 'Who this is for',
    paragraphs: ['This prototype is for adults taking part in training or research.'],
  },
  {
    heading: 'Changes to this notice',
    paragraphs: [
      'We will update the version and date of this notice, and ask you to review and agree again when the changes are material.',
    ],
  },
] as const
